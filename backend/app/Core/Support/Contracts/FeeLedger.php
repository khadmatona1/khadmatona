<?php

namespace App\Core\Support\Contracts;

/**
 * Lets another module book agency revenue (honoraires) in the Finance
 * journal without touching its tables. Published by the Finance module.
 */
interface FeeLedger
{
    /** Records a "fee" entry (agency revenue, not yet collected) and returns its id. */
    public function recordFee(string $label, int $amountCents, string $occurredOn, ?int $propertyId, ?int $commercialId, int $createdBy, ?string $notes = null): int;
}
