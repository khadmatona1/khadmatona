<?php

namespace App\Modules\Orders\Domain\Enums;

enum OrderStatus: string
{
    case Nouveau = 'nouveau';          // taken by the bot / page / staff, not confirmed yet
    case Injoignable = 'injoignable';  // staff called, no answer
    case Confirme = 'confirme';        // customer confirmed on the phone
    case Annule = 'annule';            // customer cancelled / fake
    case Envoye = 'envoye';            // handed to Ameex
    case Livre = 'livre';              // delivered and paid
    case Retour = 'retour';            // refused / returned

    public function label(): string
    {
        return match ($this) {
            self::Nouveau => 'Nouvelle',
            self::Injoignable => 'Injoignable',
            self::Confirme => 'Confirmée',
            self::Annule => 'Annulée',
            self::Envoye => 'Envoyée (Ameex)',
            self::Livre => 'Livrée',
            self::Retour => 'Retour',
        };
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
