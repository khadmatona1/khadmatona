<?php

namespace App\Modules\Finance\Infrastructure\Ledger;

use App\Core\Support\Contracts\FeeLedger;
use App\Modules\Finance\Domain\Models\FinancialEntry;

class FinanceFeeLedger implements FeeLedger
{
    public function recordFee(string $label, int $amountCents, string $occurredOn, ?int $propertyId, ?int $commercialId, int $createdBy, ?string $notes = null): int
    {
        return FinancialEntry::create([
            'kind' => 'fee', 'label' => $label, 'amount_cents' => $amountCents, 'occurred_on' => $occurredOn,
            'property_id' => $propertyId, 'commercial_id' => $commercialId, 'created_by' => $createdBy, 'notes' => $notes,
        ])->id;
    }
}
