<?php

namespace App\Modules\AdsManager\Application;

use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdAccount;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use App\Modules\AdsManager\Domain\Models\AdSet;
use App\Modules\AdsManager\Infrastructure\MetaAdsClient;
use App\Modules\AdsManager\Infrastructure\MetaAdsException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Meta -> Khadmatona: campaigns, ad sets, ads (with creative, review
 * feedback) and daily ad-level insights per platform. Changes made in Meta
 * Ads Manager therefore show up here at the next sync; changes made here are
 * pushed by CampaignService immediately.
 */
class AdsSyncService
{
    /** Meta action types counted as "conversations démarrées". */
    private const CONVERSATION_ACTIONS = ['onsite_conversion.messaging_conversation_started_7d'];

    private const LEAD_ACTIONS = ['lead', 'onsite_conversion.lead_grouped'];

    public function __construct(private readonly MetaAdsClient $meta, private readonly MetaConnectionService $connections) {}

    /** @return array{accounts: int, campaigns: int, ads: int, insight_rows: int, leads: int} */
    public function syncAll(?int $days = null): array
    {
        $connection = $this->connections->requireConnection();
        $totals = ['accounts' => 0, 'campaigns' => 0, 'ads' => 0, 'insight_rows' => 0, 'leads' => 0];

        try {
            foreach (AdAccount::where('connection_id', $connection->id)->where('is_selected', true)->get() as $account) {
                $result = $this->syncAccount($connection, $account, $days ?? ($account->last_synced_at ? 7 : 90));
                $totals['accounts']++;
                foreach (['campaigns', 'ads', 'insight_rows'] as $k) {
                    $totals[$k] += $result[$k];
                }
            }
            $totals['leads'] = $this->pullLeads($connection);
            $connection->forceFill(['last_synced_at' => now(), 'status' => 'connected', 'last_error' => null])->save();
        } catch (MetaAdsException $e) {
            $connection->forceFill(['status' => $e->isTokenProblem() ? 'needs_reconnect' : $connection->status, 'last_error' => $e->getMessage()])->save();

            throw new AdsException($e->getMessage(), 502, 'meta_'.$e->kind);
        }

        return $totals;
    }

    /**
     * Instant-form leads of the default Page, read with the Page token. Works
     * without the leadgen webhook (which stays the instant path when set up);
     * recording is idempotent, so a lead seen twice is kept once.
     */
    public function pullLeads(AdConnection $connection): int
    {
        $pageId = (string) $connection->setting('default_page_id', '');
        if ($pageId === '') {
            return 0;
        }
        $since = ($connection->last_synced_at ?? now()->subDays(7))->copy()->subHours(2)->timestamp;
        // Form leads recorded before the answers were kept: read 30 days back once
        // to fill them in, without creating prospects for those older leads.
        $backfill = ! Cache::has('ads:form-answers-backfilled') && AdProspect::where('channel', 'lead_form')->whereNull('form_answers')->exists();
        $readFrom = $backfill ? min($since, now()->subDays(30)->timestamp) : $since;
        try {
            $pageToken = $this->meta->pageToken($pageId, $connection->access_token);
            $forms = $this->meta->leadForms($pageId, $connection->access_token);
        } catch (MetaAdsException) {
            return 0; // leads_retrieval / pages_manage_ads not granted: nothing to read.
        }
        $prospects = app(ProspectService::class);
        $count = 0;
        foreach ($forms as $form) {
            try {
                foreach ($this->meta->formLeads((string) $form['id'], $pageToken, $readFrom) as $lead) {
                    $created = isset($lead['created_time']) ? Carbon::parse($lead['created_time'])->timestamp : PHP_INT_MAX;
                    if ($prospects->recordLeadAd($lead, createMissing: $created >= $since)) {
                        $count++;
                    }
                }
            } catch (MetaAdsException) {
                continue;
            }
        }
        if ($backfill) {
            Cache::forever('ads:form-answers-backfilled', true);
        }

        return $count;
    }

    /** @return array{campaigns: int, ads: int, insight_rows: int} */
    public function syncAccount(AdConnection $connection, AdAccount $account, int $days): array
    {
        $token = $connection->access_token;
        $campaignIds = [];

        foreach ($this->meta->campaigns($account->external_id, $token) as $row) {
            $campaign = AdCampaign::firstOrNew(['external_id' => (string) $row['id']]);
            $campaign->fill([
                'account_id' => $account->id,
                'name' => (string) $row['name'],
                'objective' => $row['objective'] ?? null,
                'status' => (string) ($row['status'] ?? 'PAUSED'),
                'effective_status' => $row['effective_status'] ?? null,
                'special_ad_categories' => $row['special_ad_categories'] ?? [],
                'daily_budget_cents' => isset($row['daily_budget']) ? (int) $row['daily_budget'] : null,
                'lifetime_budget_cents' => isset($row['lifetime_budget']) ? (int) $row['lifetime_budget'] : null,
                'start_time' => isset($row['start_time']) ? Carbon::parse($row['start_time']) : null,
                'stop_time' => isset($row['stop_time']) ? Carbon::parse($row['stop_time']) : null,
                'synced_at' => now(),
            ])->save();
            $campaignIds[(string) $row['id']] = $campaign->id;
        }
        // Meta no longer lists a campaign deleted in Ads Manager: mark it so it leaves the lists.
        AdCampaign::where('account_id', $account->id)->whereNotNull('external_id')
            ->whereNotIn('external_id', array_map('strval', array_keys($campaignIds)))->where('status', '!=', 'DELETED')
            ->update(['status' => 'DELETED', 'effective_status' => 'DELETED', 'synced_at' => now()]);

        $adsetIds = [];
        foreach ($this->meta->adsets($account->external_id, $token) as $row) {
            if (! isset($campaignIds[(string) ($row['campaign_id'] ?? '')])) {
                continue;
            }
            $adset = AdSet::updateOrCreate(['external_id' => (string) $row['id']], [
                'campaign_id' => $campaignIds[(string) $row['campaign_id']],
                'name' => (string) $row['name'],
                'status' => (string) ($row['status'] ?? 'PAUSED'),
                'effective_status' => $row['effective_status'] ?? null,
                'optimization_goal' => $row['optimization_goal'] ?? null,
                'destination_type' => $row['destination_type'] ?? null,
                'daily_budget_cents' => isset($row['daily_budget']) ? (int) $row['daily_budget'] : null,
                'lifetime_budget_cents' => isset($row['lifetime_budget']) ? (int) $row['lifetime_budget'] : null,
                'targeting' => $row['targeting'] ?? null,
                'start_time' => isset($row['start_time']) ? Carbon::parse($row['start_time']) : null,
                'end_time' => isset($row['end_time']) ? Carbon::parse($row['end_time']) : null,
            ]);
            $adsetIds[(string) $row['id']] = $adset->id;
        }

        $adIds = [];
        foreach ($this->meta->ads($account->external_id, $token) as $row) {
            $campaignId = $campaignIds[(string) ($row['campaign_id'] ?? '')] ?? null;
            if ($campaignId === null) {
                continue;
            }
            $creative = $row['creative'] ?? [];
            $ad = Ad::updateOrCreate(['external_id' => (string) $row['id']], [
                'campaign_id' => $campaignId,
                'adset_id' => $adsetIds[(string) ($row['adset_id'] ?? '')] ?? null,
                'name' => (string) $row['name'],
                'status' => (string) ($row['status'] ?? 'PAUSED'),
                'effective_status' => $row['effective_status'] ?? null,
                'creative_external_id' => isset($creative['id']) ? (string) $creative['id'] : null,
                'creative_type' => $this->creativeType($creative),
                'title' => $creative['title'] ?? data_get($creative, 'object_story_spec.link_data.name') ?? data_get($creative, 'object_story_spec.video_data.title'),
                'body' => $creative['body'] ?? data_get($creative, 'object_story_spec.link_data.message') ?? data_get($creative, 'object_story_spec.video_data.message'),
                'thumbnail_url' => $creative['thumbnail_url'] ?? $creative['image_url'] ?? null,
                'call_to_action' => $creative['call_to_action_type'] ?? null,
                'review_feedback' => $row['ad_review_feedback'] ?? null,
                'launched_at' => isset($row['created_time']) ? Carbon::parse($row['created_time']) : null,
            ]);
            $adIds[(string) $row['id']] = [$ad->id, $campaignId];
        }

        $since = now()->subDays(max(1, $days) - 1)->toDateString();
        $until = now()->toDateString();
        $rows = $this->insightRows($account, $token, $since, $until);
        $count = 0;
        DB::transaction(function () use ($rows, $adIds, $since, $until, $campaignIds, &$count) {
            // Replace the window so figures Meta revises (late attribution) stay exact.
            DB::table('ads_insights_daily')->whereIn('campaign_id', array_values($campaignIds))->whereBetween('date', [$since, $until])->delete();
            foreach ($rows as $row) {
                [$adId, $campaignId] = $adIds[(string) ($row['ad_id'] ?? '')] ?? [null, null];
                if ($adId === null) {
                    continue;
                }
                DB::table('ads_insights_daily')->insert([
                    'ad_id' => $adId,
                    'campaign_id' => $campaignId,
                    'date' => substr((string) $row['date_start'], 0, 10),
                    'platform' => (string) ($row['publisher_platform'] ?? 'all'),
                    'spend_cents' => (int) round(((float) ($row['spend'] ?? 0)) * 100),
                    'impressions' => (int) ($row['impressions'] ?? 0),
                    'reach' => (int) ($row['reach'] ?? 0),
                    'clicks' => (int) ($row['clicks'] ?? 0),
                    'conversations' => $this->actions($row, self::CONVERSATION_ACTIONS),
                    'meta_leads' => $this->actions($row, self::LEAD_ACTIONS),
                    'frequency' => isset($row['frequency']) ? (float) $row['frequency'] : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $count++;
            }
        });

        $account->forceFill(['last_synced_at' => now()])->save();

        return ['campaigns' => count($campaignIds), 'ads' => count($adIds), 'insight_rows' => $count];
    }

    /** @return list<array<string, mixed>> */
    private function insightRows(AdAccount $account, string $token, string $since, string $until): array
    {
        return $this->meta->insights($account->external_id, $token, $since, $until);
    }

    /** @param  array<string, mixed>  $row  @param  list<string>  $types */
    private function actions(array $row, array $types): int
    {
        $total = 0;
        foreach ($row['actions'] ?? [] as $action) {
            if (in_array($action['action_type'] ?? '', $types, true)) {
                $total += (int) round((float) ($action['value'] ?? 0));
            }
        }

        return $total;
    }

    /** @param  array<string, mixed>  $creative */
    private function creativeType(array $creative): ?string
    {
        if ($creative === []) {
            return null;
        }
        if (isset($creative['object_story_spec']['video_data']) || ($creative['object_type'] ?? '') === 'VIDEO') {
            return 'video';
        }
        if (isset($creative['object_story_spec']['link_data']['child_attachments'])) {
            return 'carousel';
        }
        if (($creative['object_type'] ?? '') === 'SHARE' && ! isset($creative['object_story_spec'])) {
            return 'post';
        }

        return 'image';
    }
}
