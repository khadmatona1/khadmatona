<?php

namespace App\Modules\SocialPublishing\Domain\Contracts;

use App\Core\Support\Contracts\RepositoryInterface;
use App\Modules\SocialPublishing\Domain\Enums\PostStatus;
use App\Modules\SocialPublishing\Domain\Models\SocialPost;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

interface SocialPostRepositoryInterface extends RepositoryInterface
{
    /** @return Collection<int, SocialPost> Posts planned or published in the window, plus every draft and failure */
    public function forCalendar(CarbonInterface $from, CarbonInterface $to, ?PostStatus $status): Collection;

    /** @return array<string, int> Count per status */
    public function counts(CarbonInterface $monthStart, CarbonInterface $monthEnd): array;

    /** @return array<int, int> Ids of scheduled posts whose time has come */
    public function dueIds(CarbonInterface $now): array;

    /** @return array<int, int> Posts left in "publishing" with no live worker since $before */
    public function stuckIds(CarbonInterface $before): array;

    /** Moves a scheduled (or failed, for a retry) post to the queue; false if someone got there first. */
    public function queue(int $id, PostStatus $from): bool;

    /** Takes the worker lock; null when another live worker holds it or the post isn't queued. */
    public function claim(int $id): ?SocialPost;

    /** Lets go of the lock until the next run, $delaySeconds from now. */
    public function release(SocialPost $post, int $delaySeconds): void;

    public function saveContainer(SocialPost $post, ?string $containerId): void;

    public function markPublished(SocialPost $post, ?string $mediaId, ?string $permalink): void;

    public function markWaitingRetry(SocialPost $post, string $errorCode, string $message, int $delaySeconds): void;

    public function markFailed(SocialPost $post, string $errorCode, string $message): void;
}
