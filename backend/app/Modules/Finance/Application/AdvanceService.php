<?php

namespace App\Modules\Finance\Application;

use App\Models\User;
use App\Modules\Finance\Domain\Models\Advance;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AdvanceService
{
    private const PREFIX = ['advance' => 'AV', 'return' => 'RS', 'reimbursement' => 'RB'];

    public function paginate(array $filters, User $user): LengthAwarePaginator
    {
        $own = FinanceAccess::ownScope($user);
        $collaborator = $filters['user_id'] ?? null;

        return Advance::query()
            ->when($own !== null, fn ($q) => $q->where(fn ($w) => $w->where('user_id', $own)->orWhere('counterparty_id', $own)))
            ->when($collaborator, fn ($q) => $q->where(fn ($w) => $w->where('user_id', $collaborator)->orWhere('counterparty_id', $collaborator)))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('occurred_on', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('occurred_on', '<=', $v))
            ->orderByDesc('occurred_on')->orderByDesc('id')
            ->paginate(min(max((int) ($filters['per_page'] ?? 25), 5), 2000), ['*'], 'page', $filters['page'] ?? 1);
    }

    /** @param  iterable<Advance>  $advances */
    public function serializeMany(iterable $advances): array
    {
        $collection = collect($advances);
        $names = User::whereIn('id', $collection->pluck('user_id')->merge($collection->pluck('counterparty_id'))->merge($collection->pluck('validated_by'))->filter()->unique())->pluck('name', 'id')->all();

        return $collection->map(fn (Advance $a) => [
            'id' => $a->id, 'reference' => $a->reference, 'type' => $a->type,
            'user_id' => $a->user_id, 'user_name' => $names[$a->user_id] ?? null,
            'counterparty_id' => $a->counterparty_id, 'counterparty_name' => $a->counterparty_id ? ($names[$a->counterparty_id] ?? null) : null,
            'amount' => $a->amount, 'occurred_on' => $a->occurred_on->toDateString(), 'payment_method' => $a->payment_method,
            'status' => $a->status, 'validated_by_name' => $names[$a->validated_by] ?? null,
            'notes' => $a->notes,
        ])->values()->all();
    }

    public function save(array $data, User $actor, ?Advance $advance = null): Advance
    {
        $attributes = [
            'type' => $data['type'],
            'user_id' => (int) $data['user_id'],
            'counterparty_id' => isset($data['counterparty_id']) && $data['counterparty_id'] !== '' ? (int) $data['counterparty_id'] : null,
            'amount' => FinanceAccess::money($data['amount']),
            'occurred_on' => $data['occurred_on'],
            'payment_method' => $data['payment_method'] ?? 'cash',
            'notes' => $data['notes'] ?? null,
        ];
        if (! FinanceAccess::canManage($actor)) {
            // A collaborator can only declare money leaving their own hands:
            // funds they handed to a colleague, or unused funds they gave back.
            abort_if($attributes['type'] === 'reimbursement', 403);
            if ($attributes['type'] === 'advance') {
                $attributes['counterparty_id'] = $actor->id;
            } else {
                $attributes['user_id'] = $actor->id;
            }
            abort_if($advance !== null && ($advance->status !== 'pending' || $advance->created_by !== $actor->id), 403);
        }
        abort_if($attributes['counterparty_id'] === $attributes['user_id'], 422, 'Le bénéficiaire et la contrepartie doivent être différents.');
        if ($advance === null) {
            $status = FinanceAccess::canManage($actor)
                ? ['status' => 'validated', 'validated_by' => $actor->id, 'validated_at' => now()]
                : ['status' => 'pending'];
            $advance = Advance::create($attributes + ['created_by' => $actor->id] + $status);
            $advance->update(['reference' => sprintf('%s-%s-%04d', self::PREFIX[$attributes['type']], substr($attributes['occurred_on'], 0, 4), $advance->id)]);
        } else {
            $advance->update($attributes);
        }

        return $advance->refresh();
    }

    public function setStatus(Advance $advance, string $status, User $actor): Advance
    {
        $advance->update(['status' => $status, 'validated_by' => $actor->id, 'validated_at' => now()]);

        return $advance->refresh();
    }
}
