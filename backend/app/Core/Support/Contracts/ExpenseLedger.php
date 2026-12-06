<?php

namespace App\Core\Support\Contracts;

use Carbon\CarbonInterface;

/**
 * Property expenses recorded in the Finance module's single expense journal,
 * in the shape the Rental owner statement already sums (cents, payer
 * "owner" or "khadmatona"). Expenses billed to a tenant are left out: they
 * are neither the owner's nor KHADMATONA's cost.
 */
interface ExpenseLedger
{
    /**
     * @param  array<int, int>|null  $propertyIds
     * @return array<int, array{owner: int, khadmatona: int}> Keyed by property_id.
     */
    public function costsByProperty(CarbonInterface $from, CarbonInterface $to, ?array $propertyIds = null): array;

    /**
     * @param  array<int, int>|null  $propertyIds
     * @return array<int, array{property_id: int, source: string, category: string, label: string, date: string, amount: int, charged_to: string}>
     */
    public function costLines(CarbonInterface $from, CarbonInterface $to, ?array $propertyIds = null): array;
}
