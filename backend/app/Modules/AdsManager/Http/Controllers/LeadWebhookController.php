<?php

namespace App\Modules\AdsManager\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use App\Modules\AdsManager\Infrastructure\MetaAdsClient;
use App\Modules\AdsManager\Infrastructure\MetaAdsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Page `leadgen` webhook (Lead Ads). GET = subscription handshake with
 * META_ADS_WEBHOOK_VERIFY_TOKEN; POST = signed by the Meta app secret
 * (checked in VerifyAdsWebhookSignature), then each lead is fetched from the
 * Graph API and attributed to its ad.
 */
class LeadWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $expected = (string) config('services.meta_social.webhook_verify_token');
        abort_if($expected === '' || $request->query('hub_mode') !== 'subscribe' || ! hash_equals($expected, (string) $request->query('hub_verify_token', '')), 403);

        return response((string) $request->query('hub_challenge', ''), 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request, MetaAdsClient $meta, ProspectService $prospects): JsonResponse
    {
        $connection = AdConnection::where('platform', 'meta')->first();
        foreach ((array) $request->json('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? null) !== 'leadgen' || empty($change['value']['leadgen_id']) || ! $connection) {
                    continue;
                }
                try {
                    $prospects->recordLeadAd($meta->lead((string) $change['value']['leadgen_id'], $connection->access_token));
                } catch (MetaAdsException $e) {
                    Log::warning('ads.leadgen.fetch_failed', ['leadgen_id' => $change['value']['leadgen_id'], 'message' => $e->getMessage()]);
                }
            }
        }

        return response()->json(['success' => true]);
    }
}
