<?php

namespace App\Modules\Rental\Infrastructure\Ledger;

use App\Core\Support\Contracts\RentalLedger;
use App\Modules\Rental\Domain\Contracts\CleaningRepositoryInterface;
use App\Modules\Rental\Domain\Contracts\MaintenanceRepositoryInterface;
use App\Modules\Rental\Domain\Contracts\ReservationRepositoryInterface;
use App\Modules\Rental\Domain\Enums\ReservationStatus;
use App\Modules\Rental\Domain\Models\ManagedProperty;
use App\Modules\Rental\Domain\Models\Reservation;
use Carbon\CarbonInterface;

/**
 * Publishes rental figures to other modules through the Core RentalLedger
 * contract, reusing the same queries as the owner statement so both always agree.
 */
class EloquentRentalLedger implements RentalLedger
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly CleaningRepositoryInterface $cleanings,
        private readonly MaintenanceRepositoryInterface $maintenance,
    ) {}

    public function contracts(?array $propertyIds = null): array
    {
        return ManagedProperty::query()
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->orderBy('property_id')
            ->get(['id', 'property_id', 'contract_type', 'commission_rate_bp', 'owner_rent', 'is_active'])
            ->mapWithKeys(fn (ManagedProperty $managed) => [$managed->property_id => [
                'property_id' => $managed->property_id,
                'contract_type' => $managed->contract_type->value,
                'commission_rate_bp' => $managed->commission_rate_bp,
                'owner_rent' => $managed->owner_rent,
                'is_active' => $managed->is_active,
            ]])
            ->all();
    }

    public function revenue(CarbonInterface $from, CarbonInterface $to, ?array $propertyIds = null): array
    {
        $revenue = $this->reservations->revenueByProperty($from, $to, $propertyIds);

        $collected = Reservation::query()
            ->where('status', ReservationStatus::CheckedOut->value)
            ->whereBetween('check_in_date', [$from->toDateString(), $to->toDateString()])
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->get(['property_id', 'total_amount'])
            ->groupBy('property_id')
            ->map(fn ($rows) => $rows->sum(fn ($row) => (int) $row->total_amount));

        foreach ($revenue as $propertyId => &$row) {
            $row['collected'] = (int) ($collected[$propertyId] ?? 0);
        }
        unset($row);

        return $revenue;
    }

    public function operatingCosts(CarbonInterface $from, CarbonInterface $to, ?array $propertyIds = null): array
    {
        $costs = [];
        foreach (['cleaning' => $this->cleanings, 'maintenance' => $this->maintenance] as $kind => $source) {
            foreach ($source->costsByProperty($from, $to, $propertyIds) as $propertyId => $byPayer) {
                $costs[$propertyId] ??= ['cleaning' => ['owner' => 0, 'khadmatona' => 0], 'maintenance' => ['owner' => 0, 'khadmatona' => 0]];
                $costs[$propertyId][$kind] = ['owner' => (int) ($byPayer['owner'] ?? 0), 'khadmatona' => (int) ($byPayer['khadmatona'] ?? 0)];
            }
        }

        return $costs;
    }
}
