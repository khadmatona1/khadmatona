<?php

namespace App\Modules\SocialPublishing\Application;

use App\Modules\SocialPublishing\Application\Jobs\PublishSocialPostJob;
use App\Modules\SocialPublishing\Domain\Contracts\SocialAccountRepositoryInterface;
use App\Modules\SocialPublishing\Domain\Contracts\SocialPostRepositoryInterface;
use App\Modules\SocialPublishing\Domain\Enums\PostStatus;
use App\Modules\SocialPublishing\Domain\Enums\PostType;
use App\Modules\SocialPublishing\Domain\Enums\SocialPlatform;
use App\Modules\SocialPublishing\Domain\Exceptions\SocialPublishingConflict;
use App\Modules\SocialPublishing\Domain\Models\SocialPost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Free Instagram posts: draft, schedule, publish now, retry. Instagram's
 * own rules (media per type, hashtags) are checked here so a post fails on
 * save, while someone is looking, rather than at 19:00 with nobody around.
 */
class SocialPostService
{
    public const ACTION_DRAFT = 'draft';

    public const ACTION_SCHEDULE = 'schedule';

    public const ACTION_PUBLISH_NOW = 'publish_now';

    private const MAX_HASHTAGS = 30;

    public function __construct(
        private readonly SocialPostRepositoryInterface $posts,
        private readonly SocialAccountRepositoryInterface $accounts,
        private readonly PostMediaStore $media,
    ) {}

    /** @param  array<string, mixed>  $data  validated StoreSocialPostRequest */
    public function create(int $userId, array $data): SocialPost
    {
        $attributes = $this->attributes($data);

        /** @var SocialPost $post */
        $post = $this->posts->create([
            'created_by' => $userId,
            'platform' => SocialPlatform::Instagram,
            ...$attributes,
        ]);

        $this->dispatchIfQueued($post);

        return $post->refresh();
    }

    /** @param  array<string, mixed>  $data */
    public function update(SocialPost $post, array $data): SocialPost
    {
        if (! $post->status->isEditable()) {
            throw new SocialPublishingConflict('post_not_editable');
        }

        $this->posts->update($post, [
            ...$this->attributes($data),
            // A new container: the media or caption may have changed.
            'platform_container_id' => null,
            'error_code' => null,
            'error_message' => null,
            'retry_count' => 0,
        ]);

        $this->dispatchIfQueued($post);

        return $post->refresh();
    }

    public function delete(SocialPost $post): void
    {
        if ($post->status === PostStatus::Publishing) {
            throw new SocialPublishingConflict('post_publishing');
        }

        $this->posts->delete($post);
    }

    public function retry(SocialPost $post): SocialPost
    {
        if ($post->status !== PostStatus::Failed) {
            throw new SocialPublishingConflict('not_retryable');
        }

        $this->ensureAccount();
        $post->update(['retry_count' => 0]);

        if ($this->posts->queue($post->id, PostStatus::Failed)) {
            PublishSocialPostJob::dispatch($post->id);
        }

        return $post->refresh();
    }

    /**
     * The scheduler's every-minute pass: queue what's due, and re-dispatch
     * anything a lost job left in "publishing".
     *
     * @return int How many posts were dispatched
     */
    public function dispatchDue(): int
    {
        $dispatched = 0;

        foreach ($this->posts->dueIds(now()) as $id) {
            if ($this->posts->queue($id, PostStatus::Scheduled)) {
                PublishSocialPostJob::dispatch($id);
                $dispatched++;
            }
        }

        foreach ($this->posts->stuckIds(now()->subMinutes(15)) as $id) {
            Log::warning('social.post_redispatched', ['post_id' => $id]);
            PublishSocialPostJob::dispatch($id);
            $dispatched++;
        }

        return $dispatched;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $type = PostType::from($data['type']);
        $media = array_values(array_map(fn (array $item) => [
            'kind' => (string) $item['kind'],
            'source' => (string) $item['source'],
            'ref' => (string) $item['ref'],
        ], $data['media'] ?? []));
        $caption = trim((string) ($data['caption'] ?? ''));
        $action = $data['action'];

        $this->checkMedia($type, $media, $action !== self::ACTION_DRAFT);

        if (preg_match_all('/#[\p{L}\p{N}_]+/u', $caption) > self::MAX_HASHTAGS) {
            throw new SocialPublishingConflict('too_many_hashtags', status: 422);
        }

        $scheduledAt = isset($data['scheduled_at']) ? CarbonImmutable::parse($data['scheduled_at'])->utc() : null;

        if ($action === self::ACTION_SCHEDULE) {
            if ($scheduledAt === null || $scheduledAt->lt(now()->addMinute())) {
                throw new SocialPublishingConflict('schedule_in_past', status: 422);
            }

            $this->ensureAccount();
        }

        if ($action === self::ACTION_PUBLISH_NOW) {
            $this->ensureAccount();
        }

        return [
            'type' => $type,
            'caption' => $caption === '' ? null : $caption,
            'media' => $media,
            'crop' => $data['crop'] ?? '4:5',
            'status' => match ($action) {
                self::ACTION_SCHEDULE => PostStatus::Scheduled,
                self::ACTION_PUBLISH_NOW => PostStatus::Publishing,
                default => PostStatus::Draft,
            },
            'scheduled_at' => $action === self::ACTION_PUBLISH_NOW ? now() : $scheduledAt,
            'locked_at' => null,
            'next_run_at' => null,
        ];
    }

    /** @param  array<int, array{kind: string, source: string, ref: string}>  $media */
    private function checkMedia(PostType $type, array $media, bool $complete): void
    {
        foreach ($media as $item) {
            if (! $this->media->isValidReference($item)) {
                throw new SocialPublishingConflict('invalid_media', status: 422);
            }
        }

        $kinds = array_column($media, 'kind');
        $images = count(array_filter($kinds, fn (string $kind) => $kind === 'image'));
        $videos = count($kinds) - $images;

        // A draft may be unfinished, but never the wrong kind of media.
        $wrongKind = match ($type) {
            PostType::Reel => $images > 0 || $videos > 1,
            PostType::Image => $videos > 0 || $images > 1,
            PostType::Carousel => $videos > 0 || $images > 10,
            PostType::Story => count($media) > 1,
        };

        $incomplete = match ($type) {
            PostType::Reel => $videos !== 1,
            PostType::Image => $images !== 1,
            PostType::Carousel => $images < 2,
            PostType::Story => count($media) !== 1,
        };

        if ($wrongKind || ($complete && $incomplete)) {
            throw new SocialPublishingConflict("media_rule_{$type->value}", status: 422);
        }
    }

    private function ensureAccount(): void
    {
        $account = $this->accounts->forPlatform(SocialPlatform::Instagram);

        if ($account === null) {
            throw new SocialPublishingConflict('account_not_connected');
        }

        if (! $account->isUsable()) {
            throw new SocialPublishingConflict('token_invalid');
        }
    }

    private function dispatchIfQueued(SocialPost $post): void
    {
        if ($post->status === PostStatus::Publishing) {
            PublishSocialPostJob::dispatch($post->id);
        }
    }
}
