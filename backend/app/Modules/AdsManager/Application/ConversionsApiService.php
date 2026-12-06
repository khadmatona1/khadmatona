<?php

namespace App\Modules\AdsManager\Application;

use App\Modules\AdsManager\Domain\Models\AdConnection;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use App\Modules\AdsManager\Infrastructure\MetaAdsClient;
use App\Modules\AdsManager\Infrastructure\MetaAdsException;
use Illuminate\Support\Facades\Log;

/**
 * CRM -> Meta Conversions API (spec §13). Off by default; the admin turns it
 * on with a dataset id. Only hashed phone / e-mail (and the Lead Ads id) are
 * sent, each event once per prospect, with a stable event_id so Meta
 * deduplicates any resend.
 */
class ConversionsApiService
{
    public function __construct(private readonly MetaAdsClient $meta) {}

    public function send(AdProspect $prospect, string $event): bool
    {
        $connection = AdConnection::where('platform', 'meta')->first();
        $dataset = $connection?->setting('capi_dataset_id');
        if (! $connection || ! $connection->setting('capi_enabled', false) || ! $dataset) {
            return false;
        }
        // Only prospects that came from an ad: the others say nothing useful to Meta.
        if (! $prospect->ad_external_id || in_array($event, $prospect->capi_sent ?? [], true)) {
            return false;
        }

        $userData = array_filter([
            'ph' => $prospect->phone ? [hash('sha256', preg_replace('/\D/', '', $prospect->phone))] : null,
            'em' => $prospect->email ? [hash('sha256', mb_strtolower(trim($prospect->email)))] : null,
            'lead_id' => $prospect->attribution_source === 'lead_ads' ? $prospect->attribution_ref : null,
        ]);
        if ($userData === []) {
            return false;
        }
        $custom = ['event_source' => 'crm', 'lead_event_source' => 'Khadmatona CRM'];
        if ($event === 'Purchase' && $prospect->revenue_cents) {
            $custom += ['value' => round($prospect->revenue_cents / 100, 2), 'currency' => 'MAD'];
        }

        try {
            $this->meta->post("{$dataset}/events", $connection->access_token, ['data' => [[
                'event_name' => $event,
                'event_time' => now()->timestamp,
                'event_id' => "kh-{$prospect->id}-{$event}",
                'action_source' => 'system_generated',
                'user_data' => $userData,
                'custom_data' => $custom,
            ]]]);
        } catch (MetaAdsException $e) {
            Log::warning('ads.capi.failed', ['prospect_id' => $prospect->id, 'event' => $event, 'message' => $e->getMessage()]);

            return false;
        }
        $prospect->forceFill(['capi_sent' => array_values(array_unique([...($prospect->capi_sent ?? []), $event]))])->saveQuietly();

        return true;
    }
}
