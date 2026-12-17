<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Core\Notification\Notifications\ShopOrderReceived;
use App\Core\Support\Http\ApiResponse;
use App\Models\User;
use App\Modules\Shop\Domain\Models\ShopOrder;
use App\Modules\Shop\Domain\ShopCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/** Public: a visitor of a product landing page places a cash-on-delivery order. */
class StoreShopOrderController
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product' => ['required', 'string', Rule::in(array_keys(ShopCatalog::PRODUCTS))],
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail) {
                if (self::normalizePhone((string) $value) === null) {
                    $fail('رقم الهاتف ماشي صحيح.');
                }
            }],
            'city' => ['required', 'string', 'min:2', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10'],
            'tracking' => ['nullable', 'array', 'max:12'],
            'tracking.*' => ['nullable', 'string', 'max:300'],
            // Honeypot: real visitors never see nor fill it.
            'website' => ['nullable', 'max:0'],
        ]);

        $product = ShopCatalog::find($data['product']);
        $quantity = min((int) $data['quantity'], $product['max_quantity']);
        $phone = self::normalizePhone($data['phone']);

        // A double tap on "Commander" must not create two orders.
        $recent = ShopOrder::where('phone', $phone)
            ->where('product', $data['product'])
            ->where('created_at', '>=', now()->subMinutes(15))
            ->latest('id')->first();
        if ($recent) {
            return ApiResponse::success(self::echo($recent), status: 200);
        }

        $order = ShopOrder::create([
            'product' => $data['product'],
            'product_name' => $product['name'],
            'brand' => $product['brand'],
            'unit_price' => $product['price'],
            'quantity' => $quantity,
            'total' => $product['price'] * $quantity,
            'full_name' => trim($data['full_name']),
            'phone' => $phone,
            'city' => trim($data['city']),
            'address' => isset($data['address']) ? trim($data['address']) : null,
            'status' => 'new',
            'tracking' => array_filter(array_merge($data['tracking'] ?? [], [
                'ip_country' => $request->header('CF-IPCountry'),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 300),
            ])),
        ]);

        $admins = User::role('Admin')->get();
        if ($admins->isNotEmpty()) {
            Notification::send($admins, new ShopOrderReceived($order->id, $order->product_name, $order->quantity, $order->city));
        }

        return ApiResponse::success(self::echo($order), status: 201);
    }

    /** Moroccan numbers become +2126XXXXXXXX; other international numbers keep their +code. */
    public static function normalizePhone(string $raw): ?string
    {
        $p = (string) preg_replace('/[\s.()\-]/', '', $raw);
        $p = (string) preg_replace('/^00/', '+', $p);
        if (preg_match('/^0([5-7]\d{8})$/', $p, $m)) {
            return '+212'.$m[1];
        }
        if (preg_match('/^212([5-7]\d{8})$/', $p, $m)) {
            return '+212'.$m[1];
        }
        if (preg_match('/^\+212([5-7]\d{8})$/', $p)) {
            return $p;
        }
        if (preg_match('/^\+[1-9]\d{6,14}$/', $p) && ! str_starts_with($p, '+212')) {
            return $p;
        }

        return null;
    }

    /** Only what the visitor typed comes back - never other orders' data. */
    private static function echo(ShopOrder $order): array
    {
        return [
            'id' => $order->id,
            'product_name' => $order->product_name,
            'quantity' => $order->quantity,
            'total' => $order->total,
        ];
    }
}
