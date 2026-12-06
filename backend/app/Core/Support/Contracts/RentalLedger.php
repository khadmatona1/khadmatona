<?php

namespace App\Core\Support\Contracts;

use Carbon\CarbonInterface;

/**
 * Read-only view of the short/long-term rental activity, published by the
 * Rental module for modules that report on it (Finance). Amounts in cents.
 */
interface RentalLedger
{
    /**
     * Managed properties and their contract terms.
     *
     * @param  array<int, int>|null  $propertyIds
     * @return array<int, array{property_id: int, contract_type: string, commission_rate_bp: int, owner_rent: int, is_active: bool}> Keyed by property_id.
     */
    public function contracts(?array $propertyIds = null): array;

    /**
     * Stay revenue (non-cancelled reservations by check-in date in [from, to]).
     * "collected" is the gross amount of checked-out stays.
     *
     * @param  array<int, int>|null  $propertyIds
     * @return array<int, array{reservations: int, nights: int, gross: int, platform_fees: int, net: int, commission: int, collected: int}> Keyed by property_id.
     */
    public function revenue(CarbonInterface $from, CarbonInterface $to, ?array $propertyIds = null): array;

    /**
     * Operating costs kept in the Rental module (done cleanings, resolved maintenance).
     *
     * @param  array<int, int>|null  $propertyIds
     * @return array<int, array{cleaning: array{owner: int, khadmatona: int}, maintenance: array{owner: int, khadmatona: int}}> Keyed by property_id.
     */
    public function operatingCosts(CarbonInterface $from, CarbonInterface $to, ?array $propertyIds = null): array;
}
