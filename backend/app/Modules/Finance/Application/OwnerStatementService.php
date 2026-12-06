<?php

namespace App\Modules\Finance\Application;

use App\Modules\Finance\Domain\Models\OwnerPayment;

/**
 * Owner statements, built from the per-property profitability rows (so the
 * commission always comes from each property's contract) plus the payments
 * recorded between KHADMATONA and the owner.
 */
class OwnerStatementService
{
    public function __construct(private readonly ProfitabilityService $profitability) {}

    public function statements(string $from, string $to, ?int $ownerId = null): array
    {
        $rows = collect($this->profitability->report($from, $to)['properties'])->filter(fn ($r) => $r['owner_contact_id'] !== null);
        if ($ownerId !== null) {
            $rows = $rows->where('owner_contact_id', $ownerId);
        }
        $payments = OwnerPayment::query()->whereBetween('paid_on', [$from, $to])
            ->when($ownerId !== null, fn ($q) => $q->where('owner_contact_id', $ownerId))
            ->orderBy('paid_on')->get();

        return $rows->groupBy('owner_contact_id')->map(function ($properties, $contactId) use ($payments) {
            $paid = $payments->where('owner_contact_id', (int) $contactId);
            $lines = $properties->map(fn ($r) => [
                'property_id' => $r['property_id'], 'title' => $r['title'], 'contract_type' => $r['contract_type'], 'case' => $r['case'],
                'commission_rate' => $r['commission_rate'], 'revenue' => $r['revenue'], 'platform_fees' => $r['platform_fees'],
                'commission' => $r['commission'], 'owner_rent' => $r['case'] === 'A' ? $r['agency_charges']['owner_rent'] : 0,
                'owner_charges' => $r['owner_charges_total'], 'owner_due' => $r['owner_due'],
            ])->values();
            $payouts = (int) $paid->where('type', 'payout')->sum('amount');
            $refunds = (int) $paid->where('type', 'owner_refund')->sum('amount');
            $due = (int) $lines->sum('owner_due');

            return [
                'owner_contact_id' => (int) $contactId,
                'owner_name' => $properties->first()['owner_name'],
                'properties' => $lines->all(),
                'revenue' => (int) $lines->sum('revenue'),
                'platform_fees' => (int) $lines->sum('platform_fees'),
                'commission' => (int) $lines->sum('commission'),
                'owner_rent' => (int) $lines->sum('owner_rent'),
                'owner_charges' => (int) $lines->sum('owner_charges'),
                'advanced_by_agency' => (int) $lines->sum('owner_charges'),
                'owner_refunds' => $refunds,
                'payouts' => $payouts,
                'net_due' => $due + $refunds - $payouts,
                'payments' => $paid->map(fn (OwnerPayment $p) => ['id' => $p->id, 'type' => $p->type, 'amount' => $p->amount, 'paid_on' => $p->paid_on->toDateString(), 'property_id' => $p->property_id, 'payment_method' => $p->payment_method, 'notes' => $p->notes])->values()->all(),
            ];
        })->sortBy('owner_name')->values()->all();
    }
}
