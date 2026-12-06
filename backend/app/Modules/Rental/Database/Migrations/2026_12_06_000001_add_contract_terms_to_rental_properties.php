<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Contract type of the "mise en gestion": management (gestion locative,
        // commission on revenue - the only case before this migration, hence
        // the default), lease / sublease (KHADMATONA rents the unit from the
        // owner for a fixed monthly rent and keeps the stay revenue), other.
        Schema::table('rental_properties', function (Blueprint $table) {
            $table->string('contract_type', 20)->default('management')->after('property_id')->index();
            // Monthly rent paid to the owner (cents) - lease / sublease only.
            $table->unsignedBigInteger('owner_rent')->default(0)->after('commission_rate_bp');
        });
    }

    public function down(): void
    {
        Schema::table('rental_properties', function (Blueprint $table) {
            $table->dropIndex(['contract_type']);
            $table->dropColumn(['contract_type', 'owner_rent']);
        });
    }
};
