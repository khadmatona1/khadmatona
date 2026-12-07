<?php

namespace App\Modules\SocialPublishing\Infrastructure\Repositories;

use App\Core\Support\Repositories\BaseRepository;
use App\Modules\SocialPublishing\Domain\Contracts\SocialPostRepositoryInterface;
use App\Modules\SocialPublishing\Domain\Enums\PostStatus;
use App\Modules\SocialPublishing\Domain\Models\SocialPost;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentSocialPostRepository extends BaseRepository implements SocialPostRepositoryInterface
{
    /** Must outlast a live PublishSocialPostJob ($timeout). */
    private const STALE_LOCK_SECONDS = 180;

    protected function model(): string
    {
        return SocialPost::class;
    }

    public function forCalendar(CarbonInterface $from, CarbonInterface $to, ?PostStatus $status): Collection
    {
        return SocialPost::query()
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status->value))
            ->where(function (Builder $q) use ($from, $to) {
                $q->whereBetween('scheduled_at', [$from, $to])
                    ->orWhereBetween('published_at', [$from, $to])
                    ->orWhere(fn (Builder $open) => $open
                        ->whereNull('scheduled_at')
                        ->whereNull('published_at'));
            })
            ->orderByRaw('COALESCE(published_at, scheduled_at, created_at) DESC')
            ->get();
    }

    public function counts(CarbonInterface $monthStart, CarbonInterface $monthEnd): array
    {
        return [
            PostStatus::Scheduled->value => SocialPost::where('status', PostStatus::Scheduled->value)->count(),
            PostStatus::Published->value => SocialPost::where('status', PostStatus::Published->value)
                ->whereBetween('published_at', [$monthStart, $monthEnd])->count(),
            PostStatus::Draft->value => SocialPost::where('status', PostStatus::Draft->value)->count(),
            PostStatus::Failed->value => SocialPost::where('status', PostStatus::Failed->value)->count(),
        ];
    }

    public function dueIds(CarbonInterface $now): array
    {
        return SocialPost::query()
            ->where('status', PostStatus::Scheduled->value)
            ->where('scheduled_at', '<=', $now)
            ->orderBy('scheduled_at')
            ->limit(50)
            ->pluck('id')
            ->all();
    }

    public function stuckIds(CarbonInterface $before): array
    {
        return SocialPost::query()
            ->where('status', PostStatus::Publishing->value)
            ->where('updated_at', '<', $before)
            ->where(fn (Builder $q) => $q
                ->whereNull('next_run_at')
                ->orWhere('next_run_at', '<', $before))
            ->where(fn (Builder $q) => $q
                ->whereNull('locked_at')
                ->orWhere('locked_at', '<', now()->subSeconds(self::STALE_LOCK_SECONDS)))
            ->limit(50)
            ->pluck('id')
            ->all();
    }

    public function queue(int $id, PostStatus $from): bool
    {
        return SocialPost::query()
            ->whereKey($id)
            ->where('status', $from->value)
            ->update([
                'status' => PostStatus::Publishing->value,
                'locked_at' => null,
                'next_run_at' => null,
                'error_code' => null,
                'error_message' => null,
                'updated_at' => now(),
            ]) === 1;
    }

    public function claim(int $id): ?SocialPost
    {
        $claimed = SocialPost::query()
            ->whereKey($id)
            ->where('status', PostStatus::Publishing->value)
            ->where(fn (Builder $q) => $q
                ->whereNull('locked_at')
                ->orWhere('locked_at', '<', now()->subSeconds(self::STALE_LOCK_SECONDS)))
            // A duplicate job can't jump a wait Instagram asked for.
            ->where(fn (Builder $q) => $q
                ->whereNull('next_run_at')
                ->orWhere('next_run_at', '<=', now()))
            ->update([
                'retry_count' => DB::raw('retry_count + 1'),
                'locked_at' => now(),
            ]);

        return $claimed === 1 ? SocialPost::find($id) : null;
    }

    public function release(SocialPost $post, int $delaySeconds): void
    {
        $post->update(['locked_at' => null, 'next_run_at' => now()->addSeconds($delaySeconds)]);
    }

    public function saveContainer(SocialPost $post, ?string $containerId): void
    {
        $post->update(['platform_container_id' => $containerId]);
    }

    public function markPublished(SocialPost $post, ?string $mediaId, ?string $permalink): void
    {
        $post->update([
            'status' => PostStatus::Published,
            'platform_post_id' => $mediaId,
            'permalink' => $permalink,
            'published_at' => now(),
            'locked_at' => null,
            'error_code' => null,
            'error_message' => null,
        ]);
    }

    public function markWaitingRetry(SocialPost $post, string $errorCode, string $message, int $delaySeconds): void
    {
        $post->update([
            'locked_at' => null,
            'next_run_at' => now()->addSeconds($delaySeconds),
            'error_code' => $errorCode,
            'error_message' => $message,
        ]);
    }

    public function markFailed(SocialPost $post, string $errorCode, string $message): void
    {
        $post->update([
            'status' => PostStatus::Failed,
            'locked_at' => null,
            'error_code' => $errorCode,
            'error_message' => $message,
        ]);
    }
}
