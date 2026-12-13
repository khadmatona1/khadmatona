<?php

namespace App\Modules\AdsManager\Application\Console;

use App\Modules\AdsManager\Application\AdsException;
use App\Modules\AdsManager\Application\AdsSyncService;
use App\Modules\AdsManager\Application\GoogleAdsSyncService;
use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\AdsManager\Application\TikTokAdsSyncService;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use Illuminate\Console\Command;

class SyncAdsCommand extends Command
{
    protected $signature = 'ads:sync {--days= : Window of daily insights to refresh}';

    protected $description = 'Synchronise campaigns, ads and insights from Meta Ads, Google Ads and TikTok Ads';

    public function handle(AdsSyncService $sync, GoogleAdsSyncService $google, TikTokAdsSyncService $tiktok, ProspectService $prospects): int
    {
        $days = $this->option('days') ? (int) $this->option('days') : null;
        $ok = true;
        $ran = false;

        if (AdConnection::where('platform', 'meta')->exists()) {
            $ran = true;
            try {
                $result = $sync->syncAll($days);
                $linked = $prospects->relinkUnmatched();
                $prospects->backfillFirstResponses();
                $this->info('meta '.json_encode($result + ['prospects_linked' => $linked]));
            } catch (AdsException $e) {
                $this->error('meta: '.$e->getMessage());
                $ok = false;
            }
        }

        if (AdConnection::where('platform', 'google')->exists()) {
            $ran = true;
            try {
                $this->info('google '.json_encode($google->syncAll($days)));
            } catch (AdsException $e) {
                $this->error('google: '.$e->getMessage());
                $ok = false;
            }
        }

        if (AdConnection::where('platform', 'tiktok')->exists()) {
            $ran = true;
            try {
                $this->info('tiktok '.json_encode($tiktok->syncAll($days)));
            } catch (AdsException $e) {
                $this->error('tiktok: '.$e->getMessage());
                $ok = false;
            }
        }

        if (! $ran) {
            $this->info('No ads platform connected - nothing to sync.');
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
