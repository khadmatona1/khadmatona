<?php

namespace App\Modules\Orders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Orders\Application\OrderService;
use App\Modules\Orders\Domain\Enums\OrderStatus;
use App\Modules\Orders\Domain\Models\ShopOrder;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * The orders CRM. Admin sees every order; a commercial sees the orders of the
 * brands whose WhatsApp numbers they work, and orders assigned to them.
 */
class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(OrderStatus::values())],
            'brand' => ['nullable', Rule::in(ShopOrder::BRANDS)],
            'source' => ['nullable', Rule::in(ShopOrder::SOURCES)],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:200'],
        ]);

        $query = $this->visible($request->user())
            ->with('assignee:id,name')
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($data['brand'] ?? null, fn ($q, $b) => $q->where('brand', $b))
            ->when($data['source'] ?? null, fn ($q, $s) => $q->where('source', $s))
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', date('Y-m-d', strtotime($d.' +1 day'))))
            ->when($data['q'] ?? null, function ($q, $term) {
                $digits = preg_replace('/\D+/', '', $term);
                $q->where(fn ($w) => $w->where('customer_name', 'like', "%{$term}%")
                    ->orWhere('city', 'like', "%{$term}%")
                    ->orWhere('ameex_code', 'like', "%{$term}%")
                    ->when(strlen((string) $digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', '%'.ltrim((string) $digits, '0').'%')));
            })
            ->latest('id');

        $page = $query->paginate($data['per_page'] ?? 50);

        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** Counts per status (for the tabs) and the money in each, with the same brand/date filters. */
    public function counts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'brand' => ['nullable', Rule::in(ShopOrder::BRANDS)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $rows = $this->visible($request->user())
            ->when($data['brand'] ?? null, fn ($q, $b) => $q->where('brand', $b))
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', date('Y-m-d', strtotime($d.' +1 day'))))
            ->selectRaw('status, count(*) as n, coalesce(sum(total_mad), 0) as mad')
            ->groupBy('status')->get();

        $out = [];
        foreach (OrderStatus::cases() as $s) {
            $row = $rows->first(fn ($r) => ($r->status instanceof OrderStatus ? $r->status->value : $r->status) === $s->value);
            $out[$s->value] = ['label' => $s->label(), 'count' => (int) ($row->n ?? 0), 'mad' => (int) ($row->mad ?? 0)];
        }

        return response()->json(['data' => $out]);
    }

    public function show(Request $request, ShopOrder $shopOrder): JsonResponse
    {
        $this->authorizeOrder($request->user(), $shopOrder);

        return response()->json(['data' => $shopOrder->load('assignee:id,name')]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, true);

        try {
            $order = $this->orders->create($data + ['source' => 'staff'], $request->user());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $order->fresh('assignee:id,name')], 201);
    }

    public function update(Request $request, ShopOrder $shopOrder): JsonResponse
    {
        $this->authorizeOrder($request->user(), $shopOrder);
        $data = $this->validated($request, false);

        if (array_key_exists('phone', $data)) {
            $data['phone'] = OrderService::normalizePhone((string) $data['phone']) ?? $shopOrder->phone;
        }
        if (array_key_exists('items', $data) && ! array_key_exists('total_mad', $data)) {
            $data['total_mad'] = array_sum(array_map(fn ($i) => ((int) ($i['qty'] ?? 1)) * ((int) ($i['price_mad'] ?? 0)), $data['items'] ?? []));
        }
        $status = isset($data['status']) ? OrderStatus::from($data['status']) : null;
        unset($data['status'], $data['brand']);

        $shopOrder->fill($data)->save();
        if ($status) {
            $this->orders->changeStatus($shopOrder, $status, $request->user());
        }

        return response()->json(['data' => $shopOrder->fresh('assignee:id,name')]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'brand' => [$req, Rule::in(ShopOrder::BRANDS)],
            'phone' => [$req, 'string', 'max:30'],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'items' => ['sometimes', 'nullable', 'array', 'max:10'],
            'items.*.label' => ['required', 'string', 'max:120'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.price_mad' => ['required', 'integer', 'min:0', 'max:100000'],
            'total_mad' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'ameex_code' => ['sometimes', 'nullable', 'string', 'max:60'],
            'assigned_to' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'status' => ['sometimes', Rule::in(OrderStatus::values())],
        ]);
    }

    private function visible(User $user): Builder
    {
        $query = ShopOrder::query();
        if ($user->hasRole('Admin')) {
            return $query;
        }

        $brands = WhatsAppNumber::query()->whereNotNull('brand')
            ->where(fn ($q) => $q->where('user_id', $user->id)
                ->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id)))
            ->pluck('brand')->unique()->all();

        return $query->where(fn ($q) => $q->whereIn('brand', $brands)->orWhere('assigned_to', $user->id));
    }

    private function authorizeOrder(User $user, ShopOrder $order): void
    {
        abort_unless($this->visible($user)->whereKey($order->id)->exists(), 403);
    }
}
