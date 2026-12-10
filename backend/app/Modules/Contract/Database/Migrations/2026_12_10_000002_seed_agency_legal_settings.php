<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fills the agency identity printed on contracts from the company's
 * registre de commerce extract (modèle J, RC Marrakech 183673).
 * Only empty or missing keys are written, so values the admin already
 * typed in "Infos de l'agence" are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        $values = [
            'agency_name' => 'KHADMATONA GROUP SARL',
            'agency_address' => 'RDC Prop. dite Jenan Ali 3-384, Imm. 6, Akyoud, Guéliz, Marrakech',
            'agency_phone' => '06 00 61 08 69',
            'rc' => '183673 (Marrakech)',
            'ice' => '003958427000078',
        ];

        $now = now();
        foreach ($values as $key => $value) {
            $current = DB::table('contract_settings')->where('key', $key)->value('value');
            if ($current !== null && trim((string) $current) !== '') {
                continue;
            }
            DB::table('contract_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        // Data-only migration: keep the agency settings.
    }
};
