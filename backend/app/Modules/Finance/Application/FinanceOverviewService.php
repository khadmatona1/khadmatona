<?php

namespace App\Modules\Finance\Application;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Models\User;
use App\Modules\Finance\Domain\Models\Advance;
use App\Modules\Finance\Domain\Models\Expense;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The financial dashboard: KPIs and chart series, all from live rows. */
class FinanceOverviewService
{
    public function __construct(
        private readonly CollaboratorBalanceService $balances,
        private readonly ProfitabilityService $profitability,
        private readonly PropertyDirectory $properties,
    ) {}

    public function report(string $from, string $to): array
    {
        $expenses = fn () => Expense::query()->counted()->whereBetween('paid_on', [$from, $to]);
        $collaborators = $this->balances->balances($from, $to);
        $profit = $this->profitability->report($from, $to, null, false);

        $byScope = $expenses()->toBase()->select('scope', DB::raw('sum(amount) as total'))->groupBy('scope')->pluck('total', 'scope');
        $rebill = $expenses()->where('rebillable', true)->where('rebill_status', 'pending')
            ->toBase()->select('charged_to', DB::raw('sum(amount) as total'))->groupBy('charged_to')->pluck('total', 'charged_to');

        $byCategory = $expenses()->join('finance_expense_categories as c', 'c.id', '=', 'finance_expenses.category_id')
            ->toBase()->select('c.name', DB::raw('sum(amount) as total'))->groupBy('c.name')->orderByDesc('total')->get()
            ->map(fn ($r) => ['label' => $r->name, 'value' => (int) $r->total])->all();
        $byCollaborator = $expenses()->toBase()->select('paid_by', DB::raw('sum(amount) as total'))->groupBy('paid_by')->orderByDesc('total')->get();
        $names = User::whereIn('id', $byCollaborator->pluck('paid_by'))->pluck('name', 'id');
        $byProperty = $expenses()->where('scope', 'property')->toBase()->select('property_id', DB::raw('sum(amount) as total'))
            ->groupBy('property_id')->orderByDesc('total')->limit(10)->get();
        $titles = $this->properties->titles($byProperty->pluck('property_id')->all());

        $trendStart = CarbonImmutable::parse($to)->startOfMonth()->subMonths(11);
        $trendFrom = min($trendStart->toDateString(), CarbonImmutable::parse($from)->startOfMonth()->toDateString());
        $monthly = Expense::query()->counted()->whereBetween('paid_on', [$trendFrom, $to])->get(['paid_on', 'scope', 'amount'])
            ->groupBy(fn ($e) => $e->paid_on->format('Y-m'));
        $profitTrend = collect($this->profitability->monthly($trendFrom, $to))->keyBy('month');
        $trend = [];
        for ($m = CarbonImmutable::parse($trendFrom)->startOfMonth(); $m->toDateString() <= $to; $m = $m->addMonth()) {
            $rows = $monthly[$m->format('Y-m')] ?? collect();
            $trend[] = [
                'month' => $m->format('Y-m'),
                'general' => (int) $rows->where('scope', 'general')->sum('amount'),
                'property' => (int) $rows->where('scope', 'property')->sum('amount'),
                'profit' => (int) ($profitTrend[$m->format('Y-m')]['profit'] ?? 0),
            ];
        }

        $spentFromAdvances = array_sum(array_column($collaborators, 'spent_from_advances'));
        $available = array_sum(array_map(fn ($c) => max(0, $c['available']), $collaborators));

        return [
            'from' => $from, 'to' => $to, 'currency' => 'MAD',
            'kpis' => [
                'advances_distributed' => (int) Advance::query()->counted()->where('type', 'advance')->whereNull('counterparty_id')->whereBetween('occurred_on', [$from, $to])->sum('amount'),
                'expenses_total' => (int) $byScope->sum(),
                'collaborators_available' => $available,
                'general_expenses' => (int) ($byScope['general'] ?? 0),
                'property_expenses' => (int) ($byScope['property'] ?? 0),
                'rebill_owner' => (int) ($rebill['owner'] ?? 0),
                'rebill_tenant' => (int) ($rebill['tenant'] ?? 0),
                'reimbursements_due' => array_sum(array_column($collaborators, 'to_reimburse')),
                'apartments_profit' => $profit['totals']['profit'],
                'apartments_margin' => $profit['totals']['margin'],
                'pending_expenses' => Expense::where('status', 'pending')->count(),
                'pending_advances' => Advance::where('status', 'pending')->count(),
            ],
            'collaborators' => $collaborators,
            'charts' => [
                'by_category' => $byCategory,
                'by_collaborator' => $byCollaborator->map(fn ($r) => ['label' => $names[$r->paid_by] ?? '#'.$r->paid_by, 'value' => (int) $r->total])->all(),
                'by_property' => $byProperty->map(fn ($r) => ['label' => $titles[$r->property_id] ?? '#'.$r->property_id, 'value' => (int) $r->total])->all(),
                'advances' => ['consumed' => $spentFromAdvances, 'available' => $available],
                'trend' => $trend,
            ],
        ];
    }
}
