<?php

namespace App\Modules\AdsManager\Application;

use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Infrastructure\TikTokAdsClient;

/**
 * Status and budget changes on TikTok campaigns synced into the module.
 * CampaignService keeps the rules (admin only, budget confirmation, change
 * requests, logs) and calls this for campaigns whose id starts with "tiktok:".
 */
class TikTokCampaignActions
{
    public function __construct(private readonly TikTokAdsClient $tiktok, private readonly TikTokConnectionService $connections) {}

    public static function owns(AdCampaign|Ad $subject): bool
    {
        return str_starts_with((string) $subject->external_id, 'tiktok:');
    }

    public function setCampaignStatus(AdCampaign $campaign, string $status): void
    {
        [$adv, $token] = $this->context($campaign);
        $this->connections->call(fn () => $this->tiktok->post('campaign/status/update/', $token, [
            'advertiser_id' => $adv,
            'campaign_ids' => [substr((string) $campaign->external_id, strlen('tiktok:'))],
            'operation_status' => $status === 'ACTIVE' ? 'ENABLE' : 'DISABLE',
        ]));
    }

    public function setAdStatus(Ad $ad, string $status): void
    {
        [$adv, $token] = $this->context($ad->campaign);
        $this->connections->call(fn () => $this->tiktok->post('ad/status/update/', $token, [
            'advertiser_id' => $adv,
            'ad_ids' => [substr((string) $ad->external_id, strlen('tiktok:ad:'))],
            'operation_status' => $status === 'ACTIVE' ? 'ENABLE' : 'DISABLE',
        ]));
    }

    public function setBudget(AdCampaign $campaign, int $cents): void
    {
        [$adv, $token] = $this->context($campaign);
        $this->connections->call(fn () => $this->tiktok->post('campaign/update/', $token, [
            'advertiser_id' => $adv,
            'campaign_id' => substr((string) $campaign->external_id, strlen('tiktok:')),
            'budget' => round($cents / 100, 2),
        ]));
    }

    /** @return array{0: string, 1: string} advertiser id, access token */
    private function context(AdCampaign $campaign): array
    {
        return [TikTokConnectionService::advertiserId($campaign->account), $this->connections->requireConnection()->access_token];
    }
}
