<?php

namespace App\Modules\Rental\Domain\Enums;

enum ContractType: string
{
    case Management = 'management';
    case Lease = 'lease';
    case Sublease = 'sublease';
    case Other = 'other';

    /** Lease / sublease: stay revenue belongs to KHADMATONA, the owner gets a fixed rent. */
    public function agencyOwnsRevenue(): bool
    {
        return $this === self::Lease || $this === self::Sublease;
    }
}
