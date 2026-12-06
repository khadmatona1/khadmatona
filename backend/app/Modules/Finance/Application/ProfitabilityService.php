<?php

namespace App\Modules\Finance\Application;

use App\Core\Support\Contracts\PropertyDirectory;
use App\Core\Support\Contracts\RentalLedger;
use App\Modules\Finance\Domain\Models\Expense;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Profitability of each managed property over a period.
 *
 * Case A - lease / sublease: all stay revenue is KHADMATONA's turnover; the
 *   owner's rent, platform fees and the charges KHADMATONA bears are costs.
 * Case B - management (gestion locative) / other: stay revenue belongs to
 *   the owner. KHADMATONA's turnover is only its commission (rate from the
 *   property's contract, snapshotted on each reservation); its costs are the
 *   charges it bears. Charges borne by the owner go to the owner statement.
 * Charges billed to a tenant are recoverable: neither the owner's nor KHADMATONA's.
 */
class ProfitabilityService
{
    public const BUCKETS = ['owner_rent', 'platform_fees', 'utilities', 'internet', 'cleaning', 'accessories', 'maintenance', 'repairs', 'other'];

    private const CATEGORY_BUCKET = [
        'eau' => 'utilities', 'electricite' => 'utilities', 'internet' => 'internet', 'menage' => 'cleaning',
        'accessoires' => 'accessories', 'maintenance' => 'maintenance', 'reparation' => 'repairs', 'travaux' => 'repairs',
    ];

    public function __construct(private readonly RentalLedger $rental, private readonly PropertyDirectory $properties) {}

    /** @return array{properties: array<int, array<string, mixed>>, totals: array<string, int|float|null>} */
    public function report(string $from, string $to, ?array $propertyIds = null, bool $withCards = true): array
    {
        $contracts = $this->rental->contracts($propertyIds);
        $ids = array_keys($contracts);
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        $revenue = $ids ? $this->rental->revenue($start, $end, $ids) : [];
        $ops = $ids ? $this->rental->operatingCosts($start, $end, $ids) : [];
        $charges = $this->expenseBuckets($ids, $from, $to);
        $cards = $withCards ? $this->properties->financeCards($ids) : [];

        $rows = [];
        foreach ($contracts as $id => $contract) {
            $rev = $revenue[$id] ?? ['reservations' => 0, 'nights' => 0, 'gross' => 0, 'platform_fees' => 0, 'net' => 0, 'commission' => 0, 'collected' => 0];
            $byPayer = $charges[$id] ?? [];
            foreach (['cleaning', 'maintenance'] as $kind) {
                foreach (['owner' => 'owner', 'khadmatona' => 'agency'] as $from_ => $payer) {
                    $byPayer[$payer][$kind] = ($byPayer[$payer][$kind] ?? 0) + ($ops[$id][$kind][$from_] ?? 0);
                }
            }
            $agency = array_merge(array_fill_keys(self::BUCKETS, 0), $byPayer['agency'] ?? []);
            $owner = array_merge(array_fill_keys(self::BUCKETS, 0), $byPayer['owner'] ?? []);
            $tenant = array_sum($byPayer['tenant'] ?? []);
            $caseA = in_array($contract['contract_type'], ['lease', 'sublease'], true);

            if ($caseA) {
                $agency['owner_rent'] = $this->prorate($contract['owner_rent'], $start, $end);
                $agency['platform_fees'] = $rev['platform_fees'];
                $agencyRevenue = $rev['gross'];
                $commission = 0;
                $ownerDue = $agency['owner_rent'] - array_sum($owner);
            } else {
                $agencyRevenue = $rev['commission'];
                $commission = $rev['commission'];
                $ownerDue = $rev['net'] - $commission - array_sum($owner);
            }
            $agencyCharges = array_sum($agency);
            $profit = $agencyRevenue - $agencyCharges;
            $card = $cards[$id] ?? [];

            $rows[] = [
                'property_id' => $id,
                'title' => $card['title'] ?? '#'.$id,
                'cover_image' => $card['cover_image'] ?? null,
                'owner_contact_id' => $card['owner_contact_id'] ?? null,
                'owner_name' => $card['owner_name'] ?? null,
                'contract_type' => $contract['contract_type'],
                'case' => $caseA ? 'A' : 'B',
                'commission_rate' => round($contract['commission_rate_bp'] / 100, 2),
                'monthly_owner_rent' => $contract['owner_rent'],
                'is_active' => $contract['is_active'],
                'reservations' => $rev['reservations'],
                'nights' => $rev['nights'],
                'revenue' => $rev['gross'],
                'platform_fees' => $rev['platform_fees'],
                'net_revenue' => $rev['net'],
                'collected' => $rev['collected'],
                'outstanding' => max(0, $rev['gross'] - $rev['collected']),
                'commission' => $commission,
                'agency_revenue' => $agencyRevenue,
                'agency_charges' => $agency,
                'agency_charges_total' => $agencyCharges,
                'owner_charges' => $owner,
                'owner_charges_total' => array_sum($owner),
                'tenant_rebill' => $tenant,
                'profit' => $profit,
                'margin' => $agencyRevenue > 0 ? round($profit / $agencyRevenue * 100, 2) : null,
                'owner_due' => $ownerDue,
            ];
        }

        $sum = fn (string $key) => array_sum(array_column($rows, $key));
        $agencyRevenue = $sum('agency_revenue');
        $totals = [
            'revenue' => $sum('revenue'), 'agency_revenue' => $agencyRevenue, 'commission' => $sum('commission'),
            'agency_charges_total' => $sum('agency_charges_total'), 'owner_charges_total' => $sum('owner_charges_total'),
            'profit' => $sum('profit'), 'owner_due' => $sum('owner_due'), 'outstanding' => $sum('outstanding'),
            'margin' => $agencyRevenue > 0 ? round($sum('profit') / $agencyRevenue * 100, 2) : null,
        ];

        return ['properties' => $rows, 'totals' => $totals];
    }

    /** Profit per month over the 12 months ending with $to's month (or the months of [from, to] when longer). */
    public function monthly(string $from, string $to, ?array $propertyIds = null): array
    {
        $end = CarbonImmutable::parse($to)->startOfMonth();
        $start = CarbonImmutable::parse($from)->startOfMonth();
        if ($start->diffInMonths($end) < 11) {
            $start = $end->subMonths(11);
        }
        $months = [];
        for ($month = $start; $month <= $end; $month = $month->addMonth()) {
            $report = $this->report($month->toDateString(), $month->endOfMonth()->toDateString(), $propertyIds, false);
            $months[] = ['month' => $month->format('Y-m'), 'revenue' => $report['totals']['agency_revenue'], 'charges' => $report['totals']['agency_charges_total'], 'profit' => $report['totals']['profit']];
        }

        return $months;
    }

    /** Owner rent over [from, to], prorated by day within each calendar month. */
    private function prorate(int $monthlyRent, CarbonImmutable $from, CarbonImmutable $to): int
    {
        if ($monthlyRent <= 0 || $to < $from) {
            return 0;
        }
        $total = 0.0;
        for ($cursor = $from; $cursor <= $to; $cursor = $cursor->addMonthNoOverflow()->startOfMonth()) {
            $monthEnd = $cursor->endOfMonth()->startOfDay();
            $last = $monthEnd < $to ? $monthEnd : $to;
            $total += $monthlyRent * ($cursor->diffInDays($last) + 1) / $cursor->daysInMonth;
        }

        return (int) round($total);
    }

    /** @return array<int, array<string, array<string, int>>> property => payer => bucket => cents */
    private function expenseBuckets(array $ids, string $from, string $to): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = Expense::query()->counted()->where('scope', 'property')->whereIn('property_id', $ids)
            ->whereBetween('paid_on', [$from, $to])
            ->join('finance_expense_categories as c', 'c.id', '=', 'finance_expenses.category_id')
            ->toBase()->select('property_id', 'charged_to', 'c.slug', DB::raw('sum(amount) as total'))
            ->groupBy('property_id', 'charged_to', 'c.slug')->get();
        $out = [];
        foreach ($rows as $row) {
            $bucket = self::CATEGORY_BUCKET[$row->slug] ?? 'other';
            $out[$row->property_id][$row->charged_to][$bucket] = ($out[$row->property_id][$row->charged_to][$bucket] ?? 0) + (int) $row->total;
        }

        return $out;
    }
}
