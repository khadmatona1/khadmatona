<?php

namespace App\Modules\Storefront\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Modules\Orders\Application\OrderService;
use App\Modules\Storefront\Application\MetaConversionsApi;
use App\Modules\Storefront\Http\Requests\PlaceOrderRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use InvalidArgumentException;

/**
 * The landing page's COD order form. Prices come from config, never from the
 * browser. The order lands in the Orders CRM as "nouveau"; staff confirm it
 * by phone and that confirmation is what Meta later receives as a Purchase.
 */
class PlaceOrderController extends Controller
{
    public function __invoke(PlaceOrderRequest $request, OrderService $orders, MetaConversionsApi $meta): JsonResponse
    {
        $data = $request->validated();
        $pack = config("storefront.brands.{$data['brand']}.packs.{$data['pack']}");

        try {
            $order = $orders->create([
                'brand' => $data['brand'],
                'source' => 'site',
                'phone' => $data['phone'],
                'customer_name' => $data['name'],
                'city' => $data['city'],
                'address' => $data['address'] ?? null,
                'items' => [['label' => $this->packLabel($data['pack'], $pack), 'qty' => 1, 'price_mad' => (int) $pack['price']]],
                'total_mad' => (int) $pack['price'],
                'attribution' => [
                    'pack' => $data['pack'],
                    'lead_event_id' => $data['event_id'] ?? null,
                    'event_source_url' => $data['event_source_url'] ?? null,
                    'fbp' => $data['fbp'] ?? null,
                    'fbc' => $data['fbc'] ?? null,
                    'fbclid' => $data['fbclid'] ?? null,
                    'utm_source' => $data['utm_source'] ?? null,
                    'utm_medium' => $data['utm_medium'] ?? null,
                    'utm_campaign' => $data['utm_campaign'] ?? null,
                    'utm_content' => $data['utm_content'] ?? null,
                    'utm_term' => $data['utm_term'] ?? null,
                    'client_ip' => $request->ip(),
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                ],
            ]);
        } catch (InvalidArgumentException) {
            return ApiResponse::error('رقم الهاتف ماشي صحيح', ['phone' => ['invalid']], 422, 'validation_error');
        }

        // Server copy of the browser's Lead (same event_id, Meta keeps one).
        dispatch(fn () => $meta->sendLead($order))->afterResponse();

        return ApiResponse::success(['order_id' => $order->id], [], 201);
    }

    /** "FertiMen x2", "FertiMen + BellaFert": what staff read in the CRM. */
    private function packLabel(string $key, array $pack): string
    {
        $names = ['fertiman' => 'FertiMen', 'bellafert' => 'BellaFert'];

        return collect($pack['items'])
            ->map(fn (int $qty, string $product) => ($names[$product] ?? $product).($qty > 1 ? " x{$qty}" : ''))
            ->implode(' + ')." ({$key})";
    }
}
