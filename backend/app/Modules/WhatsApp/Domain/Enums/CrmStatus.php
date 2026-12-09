<?php

namespace App\Modules\WhatsApp\Domain\Enums;

/** Where a WhatsApp conversation stands in the commercial's pipeline (CRM tabs). */
enum CrmStatus: string
{
    case Nouveau = 'nouveau';
    case PasDeReponse1 = 'pas_de_reponse_1';
    case PasDeReponse2 = 'pas_de_reponse_2';
    case Reporte = 'reporte';
    case Suivi = 'suivi';
    case Qualifie = 'qualifie';
    case Disqualifie = 'disqualifie';

    public function label(): string
    {
        return match ($this) {
            self::Nouveau => 'Nouveau message',
            self::PasDeReponse1 => 'Pas de réponse 1',
            self::PasDeReponse2 => 'Pas de réponse 2',
            self::Reporte => 'Reporté',
            self::Suivi => 'Suivi',
            self::Qualifie => 'Qualifié',
            self::Disqualifie => 'Disqualifié',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
