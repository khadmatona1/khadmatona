<?php

namespace App\Modules\Orders\Application;

use App\Models\User;
use App\Modules\Orders\Domain\Enums\OrderStatus;
use App\Modules\Orders\Domain\Events\ShopOrderStatusChanged;
use App\Modules\Orders\Domain\Models\ShopOrder;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * The one way orders are created and moved, whoever takes them (WhatsApp bot,
 * landing page, staff), so every status change fires ShopOrderStatusChanged.
 */
class OrderService
{
    /** A customer who orders again within this window updates their open order instead of creating a duplicate. */
    private const DUPLICATE_HOURS = 48;

    /**
     * @param  array{brand: string, phone: string, source?: string, customer_name?: ?string, city?: ?string,
     *     address?: ?string, items?: array<int, array{label: string, qty: int, price_mad: int}>, total_mad?: ?int,
     *     notes?: ?string, conversation_id?: ?int, attribution?: ?array<string, mixed>}  $data
     */
    public function create(array $data, ?User $by = null): ShopOrder
    {
        $brand = strtolower((string) ($data['brand'] ?? ''));
        if (! in_array($brand, ShopOrder::BRANDS, true)) {
            throw new InvalidArgumentException("Unknown brand [{$brand}].");
        }

        $phone = self::normalizePhone((string) ($data['phone'] ?? ''));
        if ($phone === null) {
            throw new InvalidArgumentException('Invalid phone number.');
        }

        $items = $this->cleanItems($data['items'] ?? []);
        $total = $data['total_mad'] ?? array_sum(array_map(fn ($i) => $i['qty'] * $i['price_mad'], $items));

        $fields = array_filter([
            'customer_name' => $this->clean($data['customer_name'] ?? null, 120),
            'city' => $this->clean($data['city'] ?? null, 80),
            'address' => $this->clean($data['address'] ?? null, 500),
            'items' => $items ?: null,
            'total_mad' => $items || isset($data['total_mad']) ? (int) $total : null,
            'notes' => $this->clean($data['notes'] ?? null, 2000),
            'conversation_id' => $data['conversation_id'] ?? null,
            'attribution' => Arr::where((array) ($data['attribution'] ?? []), fn ($v) => filled($v)) ?: null,
        ], fn ($v) => $v !== null);

        $open = ShopOrder::query()
            ->where('brand', $brand)->where('phone', $phone)
            ->whereIn('status', [OrderStatus::Nouveau, OrderStatus::Injoignable])
            ->where('created_at', '>=', now()->subHours(self::DUPLICATE_HOURS))
            ->latest('id')->first();

        if ($open) {
            $open->fill($fields)->save();

            return $open;
        }

        $order = new ShopOrder($fields + [
            'brand' => $brand,
            'phone' => $phone,
            'source' => in_array($data['source'] ?? null, ShopOrder::SOURCES, true) ? $data['source'] : 'other',
            'status' => OrderStatus::Nouveau,
            'created_by' => $by?->id,
        ]);
        $order->status_changed_at = now();
        $order->save();

        ShopOrderStatusChanged::dispatch($order, null, OrderStatus::Nouveau, $by);

        return $order;
    }

    public function changeStatus(ShopOrder $order, OrderStatus $to, ?User $by = null): ShopOrder
    {
        $from = $order->status;
        if ($from === $to) {
            return $order;
        }

        $order->status = $to;
        $order->status_changed_at = now();
        match ($to) {
            OrderStatus::Confirme => $order->confirmed_at ??= now(),
            OrderStatus::Envoye => $order->shipped_at ??= now(),
            OrderStatus::Livre => $order->delivered_at ??= now(),
            default => null,
        };
        if ($to === OrderStatus::Injoignable) {
            $order->call_attempts++;
        }
        $order->save();

        ShopOrderStatusChanged::dispatch($order, $from, $to, $by);

        return $order;
    }

    /** Moroccan numbers to 2126XXXXXXXX / 2127XXXXXXXX; other international numbers kept as digits. */
    public static function normalizePhone(string $raw): ?string
    {
        $d = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        }
        if (preg_match('/^0([5-7]\d{8})$/', $d, $m)) {
            return '212'.$m[1];
        }
        if (preg_match('/^([5-7]\d{8})$/', $d, $m)) {
            return '212'.$m[1];
        }
        if (preg_match('/^2120?([5-7]\d{8})$/', $d, $m)) {
            return '212'.$m[1];
        }

        return strlen($d) >= 10 && strlen($d) <= 15 ? $d : null;
    }

    /** @return array<int, array{label: string, qty: int, price_mad: int}> */
    private function cleanItems(mixed $items): array
    {
        return collect(is_array($items) ? $items : [])
            ->filter(fn ($i) => is_array($i) && filled($i['label'] ?? null))
            ->map(fn ($i) => [
                'label' => mb_substr(trim((string) $i['label']), 0, 120),
                'qty' => max(1, min(99, (int) ($i['qty'] ?? 1))),
                'price_mad' => max(0, (int) ($i['price_mad'] ?? 0)),
            ])->values()->all();
    }

    private function clean(mixed $v, int $max): ?string
    {
        $v = is_string($v) ? trim(preg_replace('/\s+/u', ' ', $v) ?? '') : null;

        return filled($v) ? mb_substr($v, 0, $max) : null;
    }
}
