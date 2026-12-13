<?php

namespace App\Modules\AdsManager\Application;

use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Infrastructure\GoogleAdsClient;

/**
 * Status and budget changes on Google Ads campaigns synced into the module.
 * CampaignService keeps the rules (admin only, budget confirmation, change
 * requests, logs) and calls this for campaigns whose id starts with "google:".
 */
class GoogleCampaignActions
{
    public function __construct(private readonly GoogleAdsClient $google, private readonly GoogleConnectionService $connections) {}

    public static function owns(AdCampaign|Ad $subject): bool
    {
        return str_starts_with((string) $subject->external_id, 'google:');
    }

    public function setCampaignStatus(AdCampaign $campaign, string $status): void
    {
        [$cid, $login, $token] = $this->context($campaign);
        $id = $this->campaignId($campaign);
        $this->connections->call(fn () => $this->google->mutate($cid, 'campaigns', [[
            'update' => ['resourceName' => "customers/{$cid}/campaigns/{$id}", 'status' => $status === 'ACTIVE' ? 'ENABLED' : 'PAUSED'],
            'updateMask' => 'status',
        ]], $token, $login));
    }

    public function setAdStatus(Ad $ad, string $status): void
    {
        $ref = substr((string) $ad->external_id, strlen('google:ad:'));
        if (! str_starts_with((string) $ad->external_id, 'google:ad:') || ! str_contains($ref, '~')) {
            throw new AdsException('Cette ligne regroupe toute la campagne Google : changez le statut de la campagne.', 422, 'google_not_an_ad');
        }
        [$cid, $login, $token] = $this->context($ad->campaign);
        $this->connections->call(fn () => $this->google->mutate($cid, 'adGroupAds', [[
            'update' => ['resourceName' => "customers/{$cid}/adGroupAds/{$ref}", 'status' => $status === 'ACTIVE' ? 'ENABLED' : 'PAUSED'],
            'updateMask' => 'status',
        ]], $token, $login));
    }

    public function setBudget(AdCampaign $campaign, int $cents): void
    {
        [$cid, $login, $token] = $this->context($campaign);
        $id = $this->campaignId($campaign);
        $rows = $this->connections->call(fn () => $this->google->search($cid, "SELECT campaign.campaign_budget, campaign_budget.explicitly_shared FROM campaign WHERE campaign.id = {$id}", $token, $login));
        $budget = (string) data_get($rows, '0.campaign.campaignBudget', '');
        if ($budget === '') {
            throw new AdsException('Budget Google introuvable pour cette campagne.', 422, 'google_no_budget');
        }
        if (data_get($rows, '0.campaignBudget.explicitlyShared')) {
            throw new AdsException('Ce budget Google est partagé entre plusieurs campagnes : modifiez-le dans Google Ads.', 422, 'google_shared_budget');
        }
        // Google wants micros in multiples of the currency's minimum unit: whole cents are.
        $this->connections->call(fn () => $this->google->mutate($cid, 'campaignBudgets', [[
            'update' => ['resourceName' => $budget, 'amountMicros' => (string) ($cents * 10000)],
            'updateMask' => 'amount_micros',
        ]], $token, $login));
    }

    /** @return array{0: string, 1: ?string, 2: string} customer id, login-customer-id, refresh token */
    private function context(AdCampaign $campaign): array
    {
        $connection = $this->connections->requireConnection();
        $account = $campaign->account;

        return [GoogleAdsClient::digits($account->external_id), $this->connections->loginCustomerFor($connection, $account), $connection->access_token];
    }

    private function campaignId(AdCampaign $campaign): string
    {
        return (string) (int) substr((string) $campaign->external_id, strlen('google:'));
    }
}
