<?php

namespace App\Modules\AdsManager\Domain\Enums;

/** Commercial pipeline of an advertising prospect (spec §9). */
enum ProspectStatus: string
{
    case New = 'new';
    case ToContact = 'to_contact';
    case NoAnswer = 'no_answer';
    case Callback = 'callback';
    case Contacted = 'contacted';
    case Qualifying = 'qualifying';
    case Qualified = 'qualified';
    case Disqualified = 'disqualified';
    case Appointment = 'appointment';
    case Visited = 'visited';
    case Negotiation = 'negotiation';
    case Converted = 'converted';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouveau',
            self::ToContact => 'À contacter',
            self::NoAnswer => 'Pas répondu',
            self::Callback => 'À rappeler',
            self::Contacted => 'Contacté',
            self::Qualifying => 'En cours de qualification',
            self::Qualified => 'Qualifié',
            self::Disqualified => 'Non qualifié',
            self::Appointment => 'Rendez-vous programmé',
            self::Visited => 'Visite réalisée',
            self::Negotiation => 'Négociation',
            self::Converted => 'Client converti',
            self::Lost => 'Perdu',
        };
    }

    /** Pipeline depth used by the funnel: a visited prospect was also qualified and had an appointment. */
    public function rank(): int
    {
        return match ($this) {
            self::New, self::ToContact, self::NoAnswer, self::Callback, self::Contacted, self::Qualifying, self::Disqualified, self::Lost => 0,
            self::Qualified => 1,
            self::Appointment => 2,
            self::Visited => 3,
            self::Negotiation => 4,
            self::Converted => 5,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
