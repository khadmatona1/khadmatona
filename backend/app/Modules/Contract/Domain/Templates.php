<?php

namespace App\Modules\Contract\Domain;

/**
 * Server-side view of the contract templates. The wording itself lives in the
 * frontend (frontend/admin/src/lib/contracts/templates.ts); the backend only
 * needs names, parties and the few values the alerts and Finance read.
 */
final class Templates
{
    public const ALL = [
        'bail' => ['name' => 'Contrat de bail d’habitation', 'category' => 'location', 'parties' => ['p1' => 'Le bailleur', 'p2' => 'Le locataire']],
        'bail_meuble' => ['name' => 'Bail meublé courte / moyenne durée', 'category' => 'location', 'parties' => ['p1' => 'Le bailleur', 'p2' => 'Le locataire']],
        'mandat_loc' => ['name' => 'Mandat de location / gestion', 'category' => 'location', 'parties' => ['p1' => 'Le mandant']],
        'conciergerie' => ['name' => 'Contrat de conciergerie (location courte durée)', 'category' => 'location', 'parties' => ['p1' => 'Le propriétaire']],
        'edl' => ['name' => 'État des lieux', 'category' => 'location', 'parties' => ['p1' => 'Le bailleur', 'p2' => 'Le locataire']],
        'quittance' => ['name' => 'Quittance de loyer', 'category' => 'location', 'parties' => ['p1' => 'Le bailleur', 'p2' => 'Le locataire']],
        'caution_recu' => ['name' => 'Reçu de dépôt de garantie', 'category' => 'location', 'parties' => ['p1' => 'Le bailleur', 'p2' => 'Le locataire']],
        'cles' => ['name' => 'Attestation de remise des clés', 'category' => 'location', 'parties' => ['p1' => 'Remis par', 'p2' => 'Reçu par']],
        'bon_visite' => ['name' => 'Bon de visite', 'category' => 'vente', 'parties' => ['p1' => 'Le visiteur']],
        'mandat_vente' => ['name' => 'Mandat de vente', 'category' => 'vente', 'parties' => ['p1' => 'Le mandant']],
        'offre_achat' => ['name' => 'Offre d’achat', 'category' => 'vente', 'parties' => ['p1' => 'L’acheteur', 'p2' => 'Le vendeur']],
        'fiche_notaire' => ['name' => 'Fiche de transmission au notaire', 'category' => 'vente', 'parties' => ['p1' => 'Le vendeur', 'p2' => 'L’acquéreur']],
        'honoraires' => ['name' => 'Reconnaissance d’honoraires', 'category' => 'vente', 'parties' => ['p1' => 'Le client']],
        'decharge' => ['name' => 'Décharge de remise de documents', 'category' => 'autres', 'parties' => ['p1' => 'Le client']],
    ];

    public static function ids(): array
    {
        return array_keys(self::ALL);
    }

    public static function name(string $id): string
    {
        return self::ALL[$id]['name'] ?? $id;
    }

    /** @return array<string, string> */
    public static function parties(string $id): array
    {
        return self::ALL[$id]['parties'] ?? [];
    }
}
