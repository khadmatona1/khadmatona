<?php

namespace App\Modules\AdsManager\Application;

use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdAccount;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use App\Modules\AdsManager\Domain\Models\AdSet;
use App\Modules\AdsManager\Infrastructure\TikTokAdsClient;
use App\Modules\AdsManager\Infrastructure\TikTokAdsException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * TikTok Ads -> Khadmatona, into the same tables as Meta and Google:
 * campaigns, ad groups (ads_adsets), ads and daily ad-level metrics
 * (ads_insights_daily, platform = "tiktok", conversions in meta_leads).
 * External ids are prefixed "tiktok:". Budgets come in currency units.
 */
class TikTokAdsSyncService
{
    public function __construct(private readonly TikTokAdsClient $tiktok, private readonly TikTokConnectionService $connections) {}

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
        } catch (TikTokAdsException $e) {
            $connection->forceFill(['status' => $e->isTokenProblem() ? 'needs_reconnect' : $connection->status, 'last_error' => $e->getMessage()])->save();

            throw new AdsException($e->getMessage(), 502, 'tiktok_'.$e->kind);
        }

        return $totals;
    }

    /** @return array{campaigns: int, ads: int, insight_rows: int} */
    public function syncAccount(AdConnection $connection, AdAccount $account, int $days): array
    {
        $adv = TikTokConnectionService::advertiserId($account);
        $token = $connection->access_token;

        $campaignIds = [];
        foreach ($this->tiktok->campaigns($adv, $token) as $row) {
            if (($row['operation_status'] ?? '') === 'DELETE' || str_contains((string) ($row['secondary_status'] ?? ''), 'DELETE')) {
                continue;
            }
            $mode = (string) ($row['budget_mode'] ?? '');
            $budget = isset($row['budget']) && (float) $row['budget'] > 0 ? (int) round((float) $row['budget'] * 100) : null;
            $campaign = AdCampaign::firstOrNew(['external_id' => 'tiktok:'.$row['campaign_id']]);
            $campaign->fill([
                'account_id' => $account->id,
                'name' => (string) ($row['campaign_name'] ?? $row['campaign_id']),
                'objective' => $row['objective_type'] ?? null,
                'status' => self::status((string) ($row['operation_status'] ?? 'DISABLE')),
                'effective_status' => $row['secondary_status'] ?? null,
                'special_ad_categories' => [],
                'daily_budget_cents' => $mode === 'BUDGET_MODE_DAY' ? $budget : null,
                'lifetime_budget_cents' => $mode === 'BUDGET_MODE_TOTAL' ? $budget : null,
                'synced_at' => now(),
            ])->save();
            $campaignIds[(string) $row['campaign_id']] = $campaign->id;
        }
        AdCampaign::where('account_id', $account->id)->where('external_id', 'like', 'tiktok:%')
            ->whereNotIn('external_id', array_map(fn ($id) => "tiktok:{$id}", array_keys($campaignIds)))->where('status', '!=', 'DELETED')
            ->update(['status' => 'DELETED', 'effective_status' => 'DELETED', 'synced_at' => now()]);

        $adsetIds = [];
        foreach ($this->tiktok->adgroups($adv, $token) as $row) {
            $campaignId = $campaignIds[(string) ($row['campaign_id'] ?? '')] ?? null;
            if ($campaignId === null || ($row['operation_status'] ?? '') === 'DELETE') {
                continue;
            }
            $mode = (string) ($row['budget_mode'] ?? '');
            $budget = isset($row['budget']) && (float) $row['budget'] > 0 ? (int) round((float) $row['budget'] * 100) : null;
            $adsetIds[(string) $row['adgroup_id']] = AdSet::updateOrCreate(['external_id' => 'tiktok:ag:'.$row['adgroup_id']], [
                'campaign_id' => $campaignId,
                'name' => (string) ($row['adgroup_name'] ?? $row['adgroup_id']),
                'status' => self::status((string) ($row['operation_status'] ?? 'DISABLE')),
                'effective_status' => $row['secondary_status'] ?? null,
                'optimization_goal' => $row['optimization_goal'] ?? null,
                'destination_type' => $row['promotion_type'] ?? null,
                'daily_budget_cents' => $mode === 'BUDGET_MODE_DAY' ? $budget : null,
                'lifetime_budget_cents' => $mode === 'BUDGET_MODE_TOTAL' ? $budget : null,
                'start_time' => isset($row['schedule_start_time']) ? Carbon::parse($row['schedule_start_time'], 'UTC') : null,
                'end_time' => isset($row['schedule_end_time']) ? Carbon::parse($row['schedule_end_time'], 'UTC') : null,
            ])->id;
        }

        $adIds = [];
        foreach ($this->tiktok->ads($adv, $token) as $row) {
            $campaignId = $campaignIds[(string) ($row['campaign_id'] ?? '')] ?? null;
            if ($campaignId === null || ($row['operation_status'] ?? '') === 'DELETE') {
                continue;
            }
            $secondary = (string) ($row['secondary_status'] ?? '');
            $status = self::status((string) ($row['operation_status'] ?? 'DISABLE'));
            $adIds[(string) $row['ad_id']] = [Ad::updateOrCreate(['external_id' => 'tiktok:ad:'.$row['ad_id']], [
                'campaign_id' => $campaignId,
                'adset_id' => $adsetIds[(string) ($row['adgroup_id'] ?? '')] ?? null,
                'name' => (string) ($row['ad_name'] ?? $row['ad_id']),
                'status' => $status,
                'effective_status' => match (true) {
                    str_contains($secondary, 'REJECT') => 'DISAPPROVED',
                    str_contains($secondary, 'REVIEW') => 'IN_PROCESS',
                    default => $secondary ?: $status,
                },
                'creative_external_id' => null, // not reusable by the Meta campaign builder
                'creative_type' => ! empty($row['video_id']) ? 'video' : (! empty($row['image_ids']) ? 'image' : 'unknown'),
                'title' => $row['display_name'] ?? null,
                'body' => $row['ad_text'] ?? null,
                'call_to_action' => isset($row['call_to_action']) ? mb_substr((string) $row['call_to_action'], 0, 40) : null,
                'review_feedback' => str_contains($secondary, 'REJECT') ? ['global' => ['TIKTOK' => $secondary]] : null,
                'launched_at' => isset($row['create_time']) ? Carbon::parse($row['create_time'], 'UTC') : null,
            ])->id, $campaignId];
        }

        $since = now()->subDays(max(1, $days) - 1)->toDateString();
        $until = now()->toDateString();
        $rows = $this->tiktok->dailyAdReport($adv, $token, $since, $until);
        $count = 0;
        DB::transaction(function () use ($rows, $adIds, $campaignIds, $since, $until, &$count) {
            DB::table('ads_insights_daily')->whereIn('campaign_id', array_values($campaignIds))->whereBetween('date', [$since, $until])->delete();
            foreach ($rows as $row) {
                [$adId, $campaignId] = $adIds[(string) data_get($row, 'dimensions.ad_id')] ?? [null, null];
                if ($adId === null) {
                    continue;
                }
                $m = (array) ($row['metrics'] ?? []);
                $spend = (int) round(((float) ($m['spend'] ?? 0)) * 100);
                if ($spend === 0 && (int) ($m['impressions'] ?? 0) === 0) {
                    continue; // TikTok lists every ad for every day
                }
                $date = substr((string) data_get($row, 'dimensions.stat_time_day'), 0, 10);
                // One row per ad and day, even if a day comes back in two report pages.
                DB::table('ads_insights_daily')->where(['ad_id' => $adId, 'date' => $date, 'platform' => 'tiktok'])->delete();
                DB::table('ads_insights_daily')->insert([
                    'ad_id' => $adId, 'campaign_id' => $campaignId, 'date' => $date,
                    'platform' => 'tiktok', 'spend_cents' => $spend, 'impressions' => (int) ($m['impressions'] ?? 0),
                    'reach' => (int) ($m['reach'] ?? 0), 'clicks' => (int) ($m['clicks'] ?? 0), 'conversations' => 0,
                    'meta_leads' => (int) round((float) ($m['conversion'] ?? 0)), 'frequency' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $count++;
            }
        });

        $account->forceFill(['last_synced_at' => now()])->save();

        return ['campaigns' => count($campaignIds), 'ads' => count($adIds), 'insight_rows' => $count];
    }

    /** TikTok ENABLE / DISABLE / DELETE -> the module's ACTIVE / PAUSED / DELETED. */
    public static function status(string $tiktok): string
    {
        return match ($tiktok) {
            'ENABLE' => 'ACTIVE',
            'DELETE' => 'DELETED',
            default => 'PAUSED',
        };
    }
}
