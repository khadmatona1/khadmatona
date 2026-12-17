<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Models\User;
use App\Modules\Shop\Domain\Models\ShopOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Back office list of landing-page orders: call, confirm, ship. */
class ShopOrderController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in([...ShopOrder::STATUSES, 'all'])],
            'q' => ['nullable', 'string', 'max:80'],
            'product' => ['nullable', 'string', 'max:80'],
        ]);

        $base = ShopOrder::query()
            ->when($request->filled('product'), fn ($q) => $q->where('product', $request->string('product')));

        $query = (clone $base)
            ->when($request->filled('status') && $request->input('status') !== 'all', fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim((string) $request->input('q')).'%';
                $q->where(fn ($w) => $w->where('full_name', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('city', 'like', $term));
            })
            ->latest('id');

        $orders = $query->paginate(min(100, max(5, $request->integer('per_page', 30))));
        $handlers = User::whereIn('id', $orders->pluck('handled_by')->filter()->unique())->pluck('name', 'id');

        $counts = (clone $base)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $revenue = (clone $base)->whereIn('status', ['confirmed', 'shipped', 'delivered'])->sum('total');

        return ApiResponse::success(
            $orders->getCollection()->map(fn (ShopOrder $o) => self::row($o, $handlers[$o->handled_by] ?? null))->values(),
            [
                'pagination' => [
                    'current_page' => $orders->currentPage(),
                    'last_page' => $orders->lastPage(),
                    'per_page' => $orders->perPage(),
                    'total' => $orders->total(),
                ],
                'counts' => $counts,
                'confirmed_total' => (int) $revenue,
            ],
        );
    }

    public function update(Request $request, ShopOrder $order): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(ShopOrder::STATUSES)],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'city' => ['sometimes', 'string', 'max:80'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if (isset($data['quantity'])) {
            $data['total'] = $order->unit_price * $data['quantity'];
        }
        if (($data['status'] ?? null) === 'no_answer') {
            $data['call_attempts'] = $order->call_attempts + 1;
        }
        $data['handled_by'] = $request->user()->id;

        $order->update($data);

        return ApiResponse::success(self::row($order->fresh(), $request->user()->name));
    }

    private static function row(ShopOrder $o, ?string $handler): array
    {
        return [
            'id' => $o->id,
            'product' => $o->product,
            'product_name' => $o->product_name,
            'brand' => $o->brand,
            'unit_price' => $o->unit_price,
            'quantity' => $o->quantity,
            'total' => $o->total,
            'full_name' => $o->full_name,
            'phone' => $o->phone,
            'city' => $o->city,
            'address' => $o->address,
            'status' => $o->status,
            'note' => $o->note,
            'call_attempts' => $o->call_attempts,
            'handled_by_name' => $handler,
            'tracking' => $o->tracking,
            'created_at' => $o->created_at?->toIso8601String(),
            'updated_at' => $o->updated_at?->toIso8601String(),
        ];
    }
}
