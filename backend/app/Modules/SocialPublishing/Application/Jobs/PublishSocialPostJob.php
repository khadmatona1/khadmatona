<?php

namespace App\Modules\SocialPublishing\Application\Jobs;

use App\Modules\SocialPublishing\Application\SocialPostPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Moves one free post one step forward and comes back later when Instagram
 * needs time (a Reel being processed, a retry). The publisher's own run cap
 * ends it; $tries is only a safety net above that.
 */
class PublishSocialPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 80;

    /** Must stay below the queue connection's retry_after (90s by default). */
    public int $timeout = 80;

    public function __construct(public readonly int $postId) {}

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(SocialPostPublisher $publisher): void
    {
        app()->setLocale('fr');

        $delay = $publisher->run($this->postId);

        if ($delay !== null) {
            $this->release($delay);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(SocialPostPublisher::class)->giveUp($this->postId);
    }
}
