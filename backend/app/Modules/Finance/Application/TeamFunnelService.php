<?php

namespace App\Modules\Finance\Application;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Manager view of the sales funnel per commercial for a period:
 * leads -> WhatsApp conversations -> visits -> contracts -> commissions.
 */
class TeamFunnelService
{
    /** @return array{rows: list<array<string, mixed>>, totals: array<string, int>} */
    public function report(string $from, string $to): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->endOfDay();

        $metrics = [
            'leads' => $this->count('leads', 'created_at', $start, $end, 'commercial_id'),
            'leads_closed' => $this->count('leads', 'created_at', $start, $end, 'commercial_id', fn ($q) => $q->where('status', 'closed')),
            'conversations' => $this->count('whatsapp_conversations', 'created_at', $start, $end, 'assigned_user_id', softDeletes: false),
            'visits' => $this->count('visits', 'scheduled_at', $start, $end, 'commercial_id', fn ($q) => $q->where('status', '!=', 'cancelled')),
            'visits_done' => $this->count('visits', 'scheduled_at', $start, $end, 'commercial_id', fn ($q) => $q->where('status', 'completed')),
            'contracts' => $this->count('contracts', 'created_at', $start, $end, 'commercial_id'),
            'contracts_signed' => $this->count('contracts', 'signed_at', $start, $end, 'commercial_id'),
            'fees_cents' => $this->sum('fee', $from, $to),
            'commissions_cents' => $this->sum('commission', $from, $to),
        ];

        $userIds = collect($metrics)->flatMap(fn (Collection $values) => $values->keys())->filter()->unique();
        $team = User::query()
            ->where(fn ($q) => $q->whereIn('id', $userIds)->orWhere(fn ($q) => $q->where('is_active', true)->role(['Commercial', 'SeniorCommercial'])))
            ->orderBy('name')
            ->get(['id', 'name']);

        $rows = $team->map(fn (User $user) => ['user_id' => $user->id, 'name' => $user->name]
            + collect($metrics)->map(fn (Collection $values) => (int) ($values[$user->id] ?? 0))->all())->values();

        $unassigned = collect($metrics)->map(fn (Collection $values) => (int) ($values[''] ?? 0));
        if ($unassigned->sum() > 0) {
            $rows->push(['user_id' => null, 'name' => null] + $unassigned->all());
        }

        return [
            'rows' => $rows->all(),
            'totals' => collect($metrics)->map(fn (Collection $values) => (int) $values->sum())->all(),
        ];
    }

    /** @return Collection<string, int> keyed by user id ('' = nobody) */
    private function count(string $table, string $column, Carbon $start, Carbon $end, string $userColumn, ?callable $scope = null, bool $softDeletes = true): Collection
    {
        if (! DB::getSchemaBuilder()->hasTable($table)) {
            return collect();
        }

        $query = DB::table($table)->whereBetween($column, [$start, $end]);
        if ($softDeletes) {
            $query->whereNull('deleted_at');
        }
        if ($scope) {
            $scope($query);
        }

        return $query->groupBy($userColumn)
            ->selectRaw("$userColumn as user_id, count(*) as total")
            ->pluck('total', 'user_id')
            ->mapWithKeys(fn ($total, $userId) => [(string) $userId => (int) $total]);
    }

    /** @return Collection<string, int> */
    private function sum(string $kind, string $from, string $to): Collection
    {
        return DB::table('financial_entries')
            ->whereNull('deleted_at')
            ->where('kind', $kind)
            ->whereBetween('occurred_on', [$from, $to])
            ->groupBy('commercial_id')
            ->selectRaw('commercial_id as user_id, sum(amount_cents) as total')
            ->pluck('total', 'user_id')
            ->mapWithKeys(fn ($total, $userId) => [(string) $userId => (int) $total]);
    }
}
