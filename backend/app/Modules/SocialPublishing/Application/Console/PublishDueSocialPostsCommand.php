<?php

namespace App\Modules\SocialPublishing\Application\Console;

use App\Modules\SocialPublishing\Application\SocialPostService;
use Illuminate\Console\Command;

class PublishDueSocialPostsCommand extends Command
{
    protected $signature = 'social:publish-due';

    protected $description = 'Queue the scheduled Instagram posts whose time has come.';

    public function handle(SocialPostService $posts): int
    {
        $count = $posts->dispatchDue();

        if ($count > 0) {
            $this->info("{$count} post(s) dispatched.");
        }

        return self::SUCCESS;
    }
}
