<?php

namespace App\Core\Support\Contracts;

/** The agency's legal identity, as an admin fills it in Contrats > Infos de l'agence. */
interface AgencyIdentity
{
    /** @return array{name: string, address: string, phone: string, rc: string, ice: string, cndp: string, asks_identity: bool, stamp: string} */
    public function current(): array;
}
