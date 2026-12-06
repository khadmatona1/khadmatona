<?php

namespace App\Modules\Finance\Application;

use App\Models\User;
use App\Modules\Finance\Domain\Models\Advance;
use App\Modules\Finance\Domain\Models\Expense;
use Illuminate\Support\Facades\DB;

/**
 * Real-time balance of every collaborator, computed from the single
 * expense journal and the advance operations (nothing stored, so any edit,
 * cancellation or rejection is reflected immediately). Rejected rows never count.
 *
 * Fund balance = advances received + returns received
 *              - advances handed to colleagues - funds returned - reimbursements paid out
 *              - expenses paid from the advance.
 * Reimbursements received first repay expenses paid with personal funds,
 * any excess covers an overrun (negative fund balance).
 */
class CollaboratorBalanceService
{
    private const KEYS = ['recv', 'given', 'ret', 'ret_recv', 'reimb_given', 'reimb_recv', 'spent', 'personal', 'agency_paid'];

    /** @return array<int, array<string, mixed>> */
    public function balances(string $from, string $to, ?int $only = null): array
    {
        $users = FinanceAccess::collaborators($only);
        $ids = $users->pluck('id')->all();
        $before = $this->aggregate($ids, null, date('Y-m-d', strtotime($from.' -1 day')));
        $period = $this->aggregate($ids, $from, $to);

        return $users->map(function (User $user) use ($before, $period) {
            $b = $before[$user->id];
            $p = $period[$user->id];
            $cumulative = array_combine(self::KEYS, array_map(fn ($k) => $b[$k] + $p[$k], self::KEYS));
            [$initial] = $this->settle($b);
            [$available, $owed] = $this->settle($cumulative);
            $funds = max(0, $initial) + $p['recv'] + $p['ret_recv'];

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->roles->pluck('name')->first(),
                'initial_balance' => $initial,
                'advances_received' => $p['recv'] + $p['ret_recv'],
                'advances_given' => $p['given'] + $p['ret'] + $p['reimb_given'],
                'spent_from_advances' => $p['spent'],
                'personal_expenses' => $p['personal'],
                'agency_paid_expenses' => $p['agency_paid'],
                'total_expenses' => $p['spent'] + $p['personal'] + $p['agency_paid'],
                'reimbursed' => $p['reimb_recv'],
                'available' => $available,
                'to_reimburse' => $owed,
                'consumed_percent' => $funds > 0 ? round($p['spent'] / $funds * 100, 1) : null,
                'overrun' => $available < 0,
            ];
        })->values()->all();
    }

    /** @return array{0: int, 1: int} [fund balance, amount owed to the collaborator] */
    private function settle(array $a): array
    {
        $fund = $a['recv'] + $a['ret_recv'] - $a['given'] - $a['ret'] - $a['reimb_given'] - $a['spent'];
        $coverPersonal = min($a['reimb_recv'], $a['personal']);
        $fund += $a['reimb_recv'] - $coverPersonal;
        $owed = ($a['personal'] - $coverPersonal) + max(0, -$fund);

        return [$fund, $owed];
    }

    /** @return array<int, array<string, int>> */
    private function aggregate(array $ids, ?string $from, string $to): array
    {
        $result = array_fill_keys($ids, array_fill_keys(self::KEYS, 0));
        if ($ids === []) {
            return $result;
        }
        $window = fn ($query, string $column) => $query->when($from, fn ($q) => $q->where($column, '>=', $from))->where($column, '<=', $to);

        $ops = $window(Advance::query()->counted(), 'occurred_on')
            ->where(fn ($q) => $q->whereIn('user_id', $ids)->orWhereIn('counterparty_id', $ids))
            ->toBase()->select('type', 'user_id', 'counterparty_id', DB::raw('sum(amount) as total'))
            ->groupBy('type', 'user_id', 'counterparty_id')->get();
        $asUser = ['advance' => 'recv', 'return' => 'ret', 'reimbursement' => 'reimb_recv'];
        $asCounterparty = ['advance' => 'given', 'return' => 'ret_recv', 'reimbursement' => 'reimb_given'];
        foreach ($ops as $op) {
            if (isset($result[$op->user_id])) {
                $result[$op->user_id][$asUser[$op->type]] += (int) $op->total;
            }
            if ($op->counterparty_id !== null && isset($result[$op->counterparty_id])) {
                $result[$op->counterparty_id][$asCounterparty[$op->type]] += (int) $op->total;
            }
        }

        $expenses = $window(Expense::query()->counted(), 'paid_on')->whereIn('paid_by', $ids)
            ->toBase()->select('paid_by', 'funding_source', DB::raw('sum(amount) as total'))
            ->groupBy('paid_by', 'funding_source')->get();
        $bySource = ['advance' => 'spent', 'personal' => 'personal', 'agency' => 'agency_paid'];
        foreach ($expenses as $row) {
            $result[$row->paid_by][$bySource[$row->funding_source] ?? 'agency_paid'] += (int) $row->total;
        }

        return $result;
    }

    /** Every operation touching one collaborator in [from, to], newest first. */
    public function transactions(int $userId, string $from, string $to): array
    {
        $names = User::pluck('name', 'id')->all();
        $rows = [];
        foreach (Advance::query()->counted()->where(fn ($q) => $q->where('user_id', $userId)->orWhere('counterparty_id', $userId))
            ->whereBetween('occurred_on', [$from, $to])->get() as $a) {
            $incoming = ($a->user_id === $userId) === ($a->type !== 'return');
            $other = $a->user_id === $userId ? $a->counterparty_id : $a->user_id;
            $labels = ['advance' => $incoming ? 'Avance reçue' : 'Avance remise', 'return' => $incoming ? 'Restitution reçue' : 'Restitution', 'reimbursement' => $incoming ? 'Remboursement reçu' : 'Remboursement versé'];
            $rows[] = [
                'date' => $a->occurred_on->toDateString(), 'kind' => $a->type, 'reference' => $a->reference,
                'label' => $labels[$a->type].($other ? ($incoming ? ' de ' : ' à ').($names[$other] ?? '#'.$other) : ($incoming ? ' (caisse agence)' : ' (caisse agence)')),
                'detail' => $a->notes, 'source' => null, 'status' => $a->status,
                'amount' => $incoming ? $a->amount : -$a->amount,
            ];
        }
        foreach (Expense::query()->counted()->with('category:id,name')->where('paid_by', $userId)->whereBetween('paid_on', [$from, $to])->get() as $e) {
            $rows[] = [
                'date' => $e->paid_on->toDateString(), 'kind' => 'expense', 'reference' => $e->reference,
                'label' => $e->label, 'detail' => $e->category?->name, 'source' => $e->funding_source, 'status' => $e->status,
                'amount' => -$e->amount,
            ];
        }
        usort($rows, fn ($x, $y) => [$y['date'], $y['reference']] <=> [$x['date'], $x['reference']]);

        return $rows;
    }
}
