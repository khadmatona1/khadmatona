<?php

namespace App\Modules\SocialPublishing\Application;

use App\Modules\SocialPublishing\Domain\Contracts\MetaGraphClient;
use App\Modules\SocialPublishing\Domain\Contracts\SocialAccountRepositoryInterface;
use App\Modules\SocialPublishing\Domain\Contracts\SocialPostRepositoryInterface;
use App\Modules\SocialPublishing\Domain\Enums\FailureKind;
use App\Modules\SocialPublishing\Domain\Enums\PostStatus;
use App\Modules\SocialPublishing\Domain\Enums\PostType;
use App\Modules\SocialPublishing\Domain\Enums\SocialPlatform;
use App\Modules\SocialPublishing\Domain\Exceptions\PublishFailure;
use App\Modules\SocialPublishing\Domain\Models\SocialAccount;
use App\Modules\SocialPublishing\Domain\Models\SocialPost;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One step of publishing one free post to Instagram - what
 * PublishSocialPostJob runs. Instagram works in two steps (a media
 * container, then media_publish), and a Reel's container can take minutes
 * to process, so instead of sleeping in a worker each run moves the post
 * one step forward and returns how long to wait before the next one.
 */
class SocialPostPublisher
{
    /** Between two checks of a container Instagram is still processing. */
    public const PROCESSING_RECHECK_SECONDS = 30;

    /** After a retryable failure that doesn't say when to come back. */
    public const RETRY_SECONDS = 120;

    /** Runs (checks and retries together) before giving up: about 30 minutes. */
    public const MAX_RUNS = 60;

    public function __construct(
        private readonly SocialPostRepositoryInterface $posts,
        private readonly SocialAccountRepositoryInterface $accounts,
        private readonly MetaGraphClient $meta,
        private readonly PostMediaStore $media,
    ) {}

    /** @return int|null Seconds until the next run, null when done */
    public function run(int $postId): ?int
    {
        $post = $this->posts->claim($postId);

        if ($post === null) {
            return null;
        }

        try {
            return $this->step($post);
        } catch (PublishFailure $failure) {
            return $this->handleFailure($post, $failure);
        } catch (Throwable $e) {
            Log::error('social.post_unexpected_error', ['post_id' => $post->id, 'exception' => $e::class]);
            $this->posts->markWaitingRetry($post, 'unexpected_error', __('social.errors.unexpected_error'), self::RETRY_SECONDS);

            throw $e;
        }
    }

    /** The job ran out of attempts. */
    public function giveUp(int $postId): void
    {
        /** @var SocialPost|null $post */
        $post = $this->posts->find($postId);

        if ($post === null || $post->status !== PostStatus::Publishing) {
            return;
        }

        $this->posts->markFailed($post, $post->error_code ?? 'unexpected_error', $post->error_message ?? __('social.errors.unexpected_error'));
    }

    private function step(SocialPost $post): ?int
    {
        $account = $this->accounts->forPlatform(SocialPlatform::Instagram);

        if ($account === null) {
            throw PublishFailure::permanent('account_not_connected');
        }

        if (! $account->isUsable()) {
            throw PublishFailure::tokenInvalid();
        }

        $containerId = $post->platform_container_id;

        if ($containerId === null) {
            foreach ($post->media as $item) {
                if (! $this->media->isReady($item, $this->publishCrop($post))) {
                    if ($post->retry_count >= self::MAX_RUNS) {
                        throw PublishFailure::permanent('processing_timeout');
                    }

                    $this->posts->release($post, self::PROCESSING_RECHECK_SECONDS);

                    return self::PROCESSING_RECHECK_SECONDS;
                }
            }

            $this->ensureQuota($account);
            $containerId = $this->createContainer($post, $account);
            $this->posts->saveContainer($post, $containerId);
        }

        $status = $this->meta->containerStatus($containerId, $account->access_token);

        if ($status === 'PUBLISHED') {
            // An earlier run published it and died before recording it.
            $this->posts->markPublished($post, null, null);

            return null;
        }

        if ($status === 'ERROR') {
            $this->posts->saveContainer($post, null);

            throw PublishFailure::permanent('container_error');
        }

        if ($status === 'EXPIRED') {
            $this->posts->saveContainer($post, null);

            throw PublishFailure::retryable('container_expired');
        }

        if ($status !== 'FINISHED') {
            // IN_PROGRESS: a video still being processed.
            if ($post->retry_count >= self::MAX_RUNS) {
                throw PublishFailure::permanent('processing_timeout');
            }

            $this->posts->release($post, self::PROCESSING_RECHECK_SECONDS);

            return self::PROCESSING_RECHECK_SECONDS;
        }

        $this->ensureQuota($account);
        $mediaId = $this->meta->publishContainer($account->external_id, $account->access_token, $containerId);
        $this->posts->markPublished($post, $mediaId, $this->meta->mediaPermalink($mediaId, $account->access_token));

        Log::info('social.post_published', ['post_id' => $post->id, 'type' => $post->type->value]);

        return null;
    }

    private function createContainer(SocialPost $post, SocialAccount $account): string
    {
        $igUserId = $account->external_id;
        $token = $account->access_token;
        $caption = (string) $post->caption;
        $urls = array_map(fn (array $item) => $this->media->publishUrl($item, $this->publishCrop($post)), $post->media);

        if ($urls === []) {
            throw PublishFailure::permanent('no_media');
        }

        return match ($post->type) {
            PostType::Reel => $this->meta->createVideoContainer($igUserId, $token, $urls[0], $caption, false),
            PostType::Image => $this->meta->createImageContainer($igUserId, $token, $urls[0], $caption, false),
            PostType::Story => $this->meta->createStoryContainer($igUserId, $token, $urls[0], $post->media[0]['kind'] === 'video'),
            PostType::Carousel => $this->meta->createCarouselContainer(
                $igUserId,
                $token,
                array_map(fn (string $url) => $this->meta->createImageContainer($igUserId, $token, $url, null, true), $urls),
                $caption,
            ),
        };
    }

    /** A Story is always full screen, whatever crop the post carries. */
    private function publishCrop(SocialPost $post): string
    {
        return $post->type === PostType::Story ? '9:16' : $post->crop;
    }

    private function ensureQuota(SocialAccount $account): void
    {
        ['usage' => $usage, 'total' => $total] = $this->meta->publishingQuota($account->external_id, $account->access_token);

        if ($total !== null && $usage >= $total) {
            throw PublishFailure::retryable('instagram_quota_reached', retryAfterSeconds: 3600);
        }
    }

    private function handleFailure(SocialPost $post, PublishFailure $failure): ?int
    {
        Log::warning('social.post_publish_failed', [
            'post_id' => $post->id,
            'kind' => $failure->kind->value,
            'error_code' => $failure->errorCode,
        ]);

        if ($failure->kind === FailureKind::Retryable && $post->retry_count < self::MAX_RUNS) {
            $delay = $failure->retryAfterSeconds ?? self::RETRY_SECONDS;
            $this->posts->markWaitingRetry($post, $failure->errorCode, $failure->getMessage(), $delay);

            return $delay;
        }

        if ($failure->kind === FailureKind::TokenInvalid) {
            $this->accounts->markAllNeedReconnect();
        }

        $this->posts->markFailed($post, $failure->errorCode, $failure->getMessage());

        return null;
    }
}
