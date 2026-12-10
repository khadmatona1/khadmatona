<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Contracts must show the agency's numbers (mobile/WhatsApp and landline),
 * not the manager's personal mobile that the previous migration wrote.
 */
return new class extends Migration
{
    public function up(): void
    {
        $current = DB::table('contract_settings')->where('key', 'agency_phone')->value('value');
        if ($current !== null && trim((string) $current) !== '' && trim((string) $current) !== '06 00 61 08 69') {
            return;
        }

        DB::table('contract_settings')->updateOrInsert(
            ['key' => 'agency_phone'],
            ['value' => '06 60 62 86 93 · Fixe 05 25 42 68 50', 'created_at' => now(), 'updated_at' => now()],
        );
    }

    public function down(): void
    {
        // Data-only migration.
    }
};
