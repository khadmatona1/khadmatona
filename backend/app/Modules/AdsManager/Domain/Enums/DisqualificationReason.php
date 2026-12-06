<?php

namespace App\Modules\AdsManager\Domain\Enums;

enum DisqualificationReason: string
{
    case Budget = 'budget';
    case Location = 'location';
    case WrongNumber = 'wrong_number';
    case NotInterested = 'not_interested';
    case OutOfService = 'out_of_service';
    case Spam = 'spam';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Budget => 'Budget insuffisant',
            self::Location => 'Mauvaise localisation',
            self::WrongNumber => 'Numéro incorrect',
            self::NotInterested => 'Prospect non intéressé',
            self::OutOfService => 'Demande hors service',
            self::Spam => 'Spam',
            self::Other => 'Autre',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
