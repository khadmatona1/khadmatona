<?php

namespace App\Modules\AdsManager\Application;

use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdAccount;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use App\Modules\AdsManager\Domain\Models\AdSet;
use App\Modules\AdsManager\Infrastructure\GoogleAdsClient;
use App\Modules\AdsManager\Infrastructure\GoogleAdsException;
use Illuminate\Support\Facades\DB;

/**
 * Google Ads -> Khadmatona, into the same tables as Meta so the dashboard,
 * campaigns list and Finance show both: campaigns (ads_campaigns), ad groups
 * (ads_adsets), ads (ads_ads) and daily ad-level metrics (ads_insights_daily,
 * platform = "google", conversions in meta_leads = "leads plateforme").
 * Performance Max campaigns have no ad-level rows: their metrics land on one
 * placeholder ad per campaign. External ids are prefixed "google:".
 */
class GoogleAdsSyncService
{
    public function __construct(private readonly GoogleAdsClient $google, private readonly GoogleConnectionService $connections) {}

    /** @return array{accounts: int, campaigns: int, ads: int, insight_rows: int} */
    public function syncAll(?int $days = null): array
    {
        $connection = $this->connections->requireConnection();
        $totals = ['accounts' => 0, 'campaigns' => 0, 'ads' => 0, 'insight_rows' => 0];

        try {
            foreach (AdAccount::where('connection_id', $connection->id)->where('is_selected', true)->get() as $account) {
                $result = $this->syncAccount($connection, $account, $days ?? ($account->last_synced_at ? 7 : 90));
                $totals['accounts']++;
                foreach (['campaigns', 'ads', 'insight_rows'] as $k) {
                    $totals[$k] += $result[$k];
                }
            }
            $connection->forceFill(['last_synced_at' => now(), 'status' => 'connected', 'last_error' => null])->save();
        } catch (GoogleAdsException $e) {
            $connection->forceFill(['status' => $e->isTokenProblem() ? 'needs_reconnect' : $connection->status, 'last_error' => $e->getMessage()])->save();

            throw new AdsException($e->getMessage(), 502, 'google_'.$e->kind);
        }

        return $totals;
    }

    /** @return array{campaigns: int, ads: int, insight_rows: int} */
    public function syncAccount(AdConnection $connection, AdAccount $account, int $days): array
    {
        $cid = GoogleAdsClient::digits($account->external_id);
        $login = $this->connections->loginCustomerFor($connection, $account);
        $search = fn (string $q) => $this->google->search($cid, $q, $connection->access_token, $login);

        $campaignIds = [];
        $channels = [];
        foreach ($search('SELECT campaign.id, campaign.name, campaign.status, campaign.primary_status, campaign.advertising_channel_type, '
            ."campaign_budget.amount_micros, campaign_budget.period FROM campaign WHERE campaign.status != 'REMOVED'") as $row) {
            $c = (array) $row['campaign'];
            $budget = (array) ($row['campaignBudget'] ?? []);
            $campaign = AdCampaign::firstOrNew(['external_id' => 'google:'.$c['id']]);
            $campaign->fill([
                'account_id' => $account->id,
                'name' => (string) ($c['name'] ?? $c['id']),
                'objective' => $c['advertisingChannelType'] ?? null,
                'status' => self::status((string) ($c['status'] ?? 'PAUSED')),
                'effective_status' => $c['primaryStatus'] ?? null,
                'special_ad_categories' => [],
                'daily_budget_cents' => isset($budget['amountMicros']) && ($budget['period'] ?? 'DAILY') === 'DAILY' ? self::cents($budget['amountMicros']) : null,
                'lifetime_budget_cents' => isset($budget['amountMicros']) && ($budget['period'] ?? 'DAILY') !== 'DAILY' ? self::cents($budget['amountMicros']) : null,
                'synced_at' => now(),
            ])->save();
            $campaignIds[(string) $c['id']] = $campaign->id;
            $channels[(string) $c['id']] = (string) ($c['advertisingChannelType'] ?? '');
        }
        // Removed in Google Ads: mark so it leaves the lists (kept while it has spend).
        AdCampaign::where('account_id', $account->id)->where('external_id', 'like', 'google:%')
            ->whereNotIn('external_id', array_map(fn ($id) => "google:{$id}", array_keys($campaignIds)))->where('status', '!=', 'DELETED')
            ->update(['status' => 'DELETED', 'effective_status' => 'REMOVED', 'synced_at' => now()]);

        $adsetIds = [];
        foreach ($search("SELECT ad_group.id, ad_group.name, ad_group.status, ad_group.type, campaign.id FROM ad_group WHERE ad_group.status != 'REMOVED'") as $row) {
            $g = (array) $row['adGroup'];
            $campaignId = $campaignIds[(string) data_get($row, 'campaign.id')] ?? null;
            if ($campaignId === null) {
                continue;
            }
            $adsetIds[(string) $g['id']] = AdSet::updateOrCreate(['external_id' => 'google:ag:'.$g['id']], [
                'campaign_id' => $campaignId,
                'name' => (string) ($g['name'] ?? $g['id']),
                'status' => self::status((string) ($g['status'] ?? 'PAUSED')),
                'effective_status' => $g['status'] ?? null,
                'optimization_goal' => $g['type'] ?? null,
            ])->id;
        }

        $adIds = [];
        foreach ($search('SELECT ad_group_ad.ad.id, ad_group_ad.ad.name, ad_group_ad.ad.type, ad_group_ad.ad.final_urls, ad_group_ad.status, '
            .'ad_group_ad.policy_summary.approval_status, ad_group_ad.policy_summary.policy_topic_entries, '
            .'ad_group_ad.ad.responsive_search_ad.headlines, ad_group_ad.ad.responsive_search_ad.descriptions, '
            .'ad_group_ad.ad.responsive_display_ad.headlines, ad_group_ad.ad.responsive_display_ad.descriptions, '
            ."ad_group.id, campaign.id FROM ad_group_ad WHERE ad_group_ad.status != 'REMOVED'") as $row) {
            $campaignId = $campaignIds[(string) data_get($row, 'campaign.id')] ?? null;
            if ($campaignId === null) {
                continue;
            }
            $groupId = (string) data_get($row, 'adGroup.id');
            $ad = (array) data_get($row, 'adGroupAd.ad', []);
            $type = (string) ($ad['type'] ?? '');
            $text = (array) ($ad['responsiveSearchAd'] ?? $ad['responsiveDisplayAd'] ?? []);
            $headline = data_get($text, 'headlines.0.text');
            $approval = (string) data_get($row, 'adGroupAd.policySummary.approvalStatus', '');
            $topics = collect((array) data_get($row, 'adGroupAd.policySummary.policyTopicEntries', []))
                ->filter(fn ($t) => in_array($t['type'] ?? '', ['PROHIBITED', 'LIMITED', 'AREA_OF_INTEREST_ONLY'], true))
                ->mapWithKeys(fn ($t) => [(string) ($t['topic'] ?? 'POLICY') => (string) ($t['type'] ?? '')])->all();
            $status = self::status((string) data_get($row, 'adGroupAd.status', 'PAUSED'));
            $local = Ad::updateOrCreate(['external_id' => "google:ad:{$groupId}~{$ad['id']}"], [
                'campaign_id' => $campaignId,
                'adset_id' => $adsetIds[$groupId] ?? null,
                'name' => (string) (($ad['name'] ?? '') ?: ($headline ?: 'Annonce '.$ad['id'])),
                'status' => $status,
                'effective_status' => match ($approval) {
                    'DISAPPROVED' => 'DISAPPROVED',
                    'UNDER_REVIEW', 'UNKNOWN' => $status === 'ACTIVE' ? 'IN_PROCESS' : $status,
                    default => $status,
                },
                'creative_external_id' => null, // not reusable by the Meta campaign builder
                'creative_type' => match (true) {
                    str_contains($type, 'SEARCH') || $type === 'EXPANDED_TEXT_AD' => 'search',
                    str_contains($type, 'VIDEO') => 'video',
                    str_contains($type, 'DISPLAY') || str_contains($type, 'IMAGE') => 'image',
                    default => 'unknown',
                },
                'title' => $headline,
                'body' => data_get($text, 'descriptions.0.text'),
                'call_to_action' => null,
                'review_feedback' => $topics ? ['global' => $topics] : null,
            ]);
            $adIds["{$groupId}~{$ad['id']}"] = [$local->id, $campaignId];
        }

        // Campaigns without ad-level rows (Performance Max, Smart...): one placeholder ad each.
        $withAds = array_unique(array_map(fn ($v) => $v[1], $adIds));
        $placeholders = [];
        foreach ($campaignIds as $gid => $localId) {
            if (in_array($localId, $withAds, true)) {
                continue;
            }
            $placeholders[$gid] = [Ad::updateOrCreate(['external_id' => "google:campaign:{$gid}"], [
                'campaign_id' => $localId, 'name' => 'Toute la campagne ('.($channels[$gid] ?: 'Google').')',
                'status' => AdCampaign::find($localId)?->status ?? 'PAUSED', 'creative_type' => 'unknown',
            ])->id, $localId];
        }

        $since = now()->subDays(max(1, $days) - 1)->toDateString();
        $until = now()->toDateString();
        $metrics = 'segments.date, metrics.cost_micros, metrics.impressions, metrics.clicks, metrics.conversions';
        $rows = [];
        foreach ($search("SELECT ad_group.id, ad_group_ad.ad.id, {$metrics} FROM ad_group_ad WHERE segments.date BETWEEN '{$since}' AND '{$until}'") as $row) {
            if ($target = $adIds[data_get($row, 'adGroup.id').'~'.data_get($row, 'adGroupAd.ad.id')] ?? null) {
                $rows[] = [$target, $row];
            }
        }
        if ($placeholders) {
            $ids = implode(', ', array_map('intval', array_keys($placeholders)));
            foreach ($search("SELECT campaign.id, {$metrics} FROM campaign WHERE campaign.id IN ({$ids}) AND segments.date BETWEEN '{$since}' AND '{$until}'") as $row) {
                if ($target = $placeholders[(string) data_get($row, 'campaign.id')] ?? null) {
                    $rows[] = [$target, $row];
                }
            }
        }

        $count = 0;
        DB::transaction(function () use ($rows, $campaignIds, $since, $until, &$count) {
            DB::table('ads_insights_daily')->whereIn('campaign_id', array_values($campaignIds))->whereBetween('date', [$since, $until])->delete();
            $merged = [];
            foreach ($rows as [[$adId, $campaignId], $row]) {
                $key = $adId.'|'.data_get($row, 'segments.date');
                $m = (array) ($row['metrics'] ?? []);
                $merged[$key] ??= ['ad_id' => $adId, 'campaign_id' => $campaignId, 'date' => (string) data_get($row, 'segments.date'), 'spend' => 0, 'imp' => 0, 'clicks' => 0, 'conv' => 0.0];
                $merged[$key]['spend'] += self::cents($m['costMicros'] ?? 0);
                $merged[$key]['imp'] += (int) ($m['impressions'] ?? 0);
                $merged[$key]['clicks'] += (int) ($m['clicks'] ?? 0);
                $merged[$key]['conv'] += (float) ($m['conversions'] ?? 0);
            }
            foreach ($merged as $r) {
                DB::table('ads_insights_daily')->insert([
                    'ad_id' => $r['ad_id'], 'campaign_id' => $r['campaign_id'], 'date' => $r['date'], 'platform' => 'google',
                    'spend_cents' => $r['spend'], 'impressions' => $r['imp'], 'reach' => 0, 'clicks' => $r['clicks'],
                    'conversations' => 0, 'meta_leads' => (int) round($r['conv']), 'frequency' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $count++;
            }
        });

        $account->forceFill(['last_synced_at' => now()])->save();

        return ['campaigns' => count($campaignIds), 'ads' => count($adIds) + count($placeholders), 'insight_rows' => $count];
    }

    /** Google ENABLED / PAUSED / REMOVED -> the module's ACTIVE / PAUSED / DELETED. */
    public static function status(string $google): string
    {
        return match ($google) {
            'ENABLED' => 'ACTIVE',
            'REMOVED' => 'DELETED',
            default => 'PAUSED',
        };
    }

    /** Micros (1 000 000 = 1 unit of the account currency) -> cents. */
    public static function cents(int|string|float $micros): int
    {
        return (int) round(((float) $micros) / 10000);
    }
}
