<?php

namespace App\Modules\Storefront\Application;

use App\Modules\Orders\Domain\Models\ShopOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Meta Conversions API (server-side events) for COD orders.
 *
 * - Lead: when the landing page form is sent (same event_id as the browser
 *   pixel's Lead, so Meta counts it once).
 * - Purchase: only when staff confirm (or deliver) the order, so Meta learns
 *   from real buyers, not from fake or unreachable form fills.
 *
 * Site orders are sent as action_source "website" with fbp/fbc/IP/UA.
 * WhatsApp orders that came from a click-to-WhatsApp ad (attribution.ctwa_clid)
 * are sent as "business_messaging" so Meta credits the WhatsApp ad.
 *
 * Every event is recorded in storefront_meta_events (unique per order + event),
 * which is what stops a Purchase from being sent twice (confirme then livre).
 * Without a pixel id and token nothing is sent and nothing is recorded.
 */
class MetaConversionsApi
{
    public function isConfigured(): bool
    {
        return filled(config('storefront.meta.pixel_id')) && filled(config('storefront.meta.access_token'));
    }

    public function sendLead(ShopOrder $order): void
    {
        $a = (array) $order->attribution;
        if ($order->source !== 'site' || empty($a['lead_event_id'])) {
            return;
        }

        $this->send($order, 'Lead', (string) $a['lead_event_id']);
    }

    public function sendPurchase(ShopOrder $order): void
    {
        $this->send($order, 'Purchase', 'purchase-'.$order->id);
    }

    private function send(ShopOrder $order, string $eventName, string $eventId): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $event = $this->buildEvent($order, $eventName, $eventId);
        if ($event === null) {
            return;
        }

        // Claim the (order, event) slot first: a second listener run or a
        // later status (livre after confirme) finds it taken and stops.
        $claimed = DB::table('storefront_meta_events')->insertOrIgnore([
            'shop_order_id' => $order->id,
            'event_name' => $eventName,
            'event_id' => $eventId,
            'action_source' => $event['action_source'],
            'value_mad' => $event['custom_data']['value'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($claimed === 0) {
            return;
        }

        $payload = ['data' => [$event]];
        if ($code = config('storefront.meta.test_event_code')) {
            $payload['test_event_code'] = $code;
        }

        $url = sprintf('https://graph.facebook.com/%s/%s/events', config('storefront.meta.api_version'), config('storefront.meta.pixel_id'));

        try {
            $response = Http::timeout(10)->retry(2, 500, throw: false)
                ->post($url.'?access_token='.urlencode((string) config('storefront.meta.access_token')), $payload);
            $ok = $response->successful();
            $body = mb_substr($response->body(), 0, 2000);
        } catch (Throwable $e) {
            $ok = false;
            $body = mb_substr($e->getMessage(), 0, 2000);
        }

        DB::table('storefront_meta_events')
            ->where('shop_order_id', $order->id)->where('event_name', $eventName)
            ->update(['ok' => $ok, 'response' => $body, 'updated_at' => now()]);

        if (! $ok) {
            Log::warning('Meta CAPI event failed', ['order' => $order->id, 'event' => $eventName, 'response' => $body]);
            // Free the slot so the next status change (e.g. livre) can retry.
            DB::table('storefront_meta_events')
                ->where('shop_order_id', $order->id)->where('event_name', $eventName)->delete();
        }
    }

    /** @return array<string, mixed>|null */
    private function buildEvent(ShopOrder $order, string $eventName, string $eventId): ?array
    {
        $a = (array) $order->attribution;
        $user = $this->userData($order);

        if ($order->source === 'site') {
            $source = 'website';
            $user += array_filter([
                'client_ip_address' => $a['client_ip'] ?? null,
                'client_user_agent' => $a['user_agent'] ?? null,
                'fbp' => $a['fbp'] ?? null,
                'fbc' => $a['fbc'] ?? null,
            ]);
        } elseif (! empty($a['ctwa_clid'])) {
            $pageId = config('storefront.meta.page_id');
            if (blank($pageId)) {
                return null; // CTWA events need the Facebook page id
            }
            $source = 'business_messaging';
            $user += ['ctwa_clid' => $a['ctwa_clid'], 'page_id' => (string) $pageId];
        } else {
            return null; // no ad click to attribute it to
        }

        $items = (array) $order->items;
        $event = [
            'event_name' => $eventName,
            'event_time' => now()->timestamp,
            'event_id' => $eventId,
            'action_source' => $source,
            'user_data' => $user,
            'custom_data' => array_filter([
                'currency' => 'MAD',
                'value' => (int) ($order->total_mad ?? 0),
                'content_type' => 'product',
                'content_ids' => [(string) ($a['pack'] ?? $order->brand)],
                'num_items' => array_sum(array_map(fn ($i) => (int) ($i['qty'] ?? 1), $items)) ?: 1,
                'order_id' => (string) $order->id,
            ], fn ($v) => $v !== null && $v !== ''),
        ];
        if ($source === 'website') {
            $event['event_source_url'] = $a['event_source_url'] ?? null;
            $event = array_filter($event, fn ($v) => $v !== null);
        } else {
            $event['messaging_channel'] = 'whatsapp';
        }

        return $event;
    }

    /** Hashed customer data (SHA-256, normalised as Meta asks). */
    private function userData(ShopOrder $order): array
    {
        $hash = fn (?string $v) => filled($v) ? hash('sha256', $v) : null;
        $phone = preg_replace('/\D/', '', (string) $order->phone);
        $name = trim(mb_strtolower((string) $order->customer_name));
        $parts = preg_split('/\s+/u', $name, 2) ?: [];

        return array_filter([
            'ph' => [$hash($phone)],
            'external_id' => [$hash($phone)],
            'fn' => isset($parts[0]) && $parts[0] !== '' ? [$hash($parts[0])] : null,
            'ln' => isset($parts[1]) ? [$hash($parts[1])] : null,
            'country' => [$hash('ma')],
        ]);
    }
}
