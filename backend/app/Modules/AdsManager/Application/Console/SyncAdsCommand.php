<?php

namespace App\Modules\AdsManager\Application\Console;

use App\Modules\AdsManager\Application\AdsException;
use App\Modules\AdsManager\Application\AdsSyncService;
use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use Illuminate\Console\Command;

class SyncAdsCommand extends Command
{
    protected $signature = 'ads:sync {--days= : Window of daily insights to refresh}';

    protected $description = 'Synchronise campaigns, ads and insights from Meta Ads';

    public function handle(AdsSyncService $sync, ProspectService $prospects): int
    {
        if (! AdConnection::where('platform', 'meta')->exists()) {
            $this->info('Meta Ads not connected - nothing to sync.');

            return self::SUCCESS;
        }
        try {
            $result = $sync->syncAll($this->option('days') ? (int) $this->option('days') : null);
        } catch (AdsException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $linked = $prospects->relinkUnmatched();
        $prospects->backfillFirstResponses();
        $this->info(json_encode($result + ['prospects_linked' => $linked]));

        return self::SUCCESS;
    }
}
