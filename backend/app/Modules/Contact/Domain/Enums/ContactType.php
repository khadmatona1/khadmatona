<?php

namespace App\Modules\Contact\Domain\Enums;

enum ContactType: string
{
    // Clients
    case Buyer = 'buyer';
    case Seller = 'seller';
    case Tenant = 'tenant';
    case Landlord = 'landlord';

    // Partners (real-estate professionals)
    case Agency = 'agency';
    case Broker = 'broker';
    case Promoter = 'promoter';

    /**
     * @return array<int, string>
     */
    public static function partnerValues(): array
    {
        return [self::Agency->value, self::Broker->value, self::Promoter->value];
    }

    /**
     * @return array<int, string>
     */
    public static function clientValues(): array
    {
        return [self::Buyer->value, self::Seller->value, self::Tenant->value, self::Landlord->value];
    }

    public function isPartner(): bool
    {
        return in_array($this->value, self::partnerValues(), true);
    }
}
