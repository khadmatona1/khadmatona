<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partner contacts (agencies, independent brokers/samsars, property
 * developers/promoteurs) need the company name, the Instagram handle and the
 * city on top of the existing name/phone/email/whatsapp columns, so the team
 * can gather every professional in a city (Marrakech first) into a WhatsApp
 * community.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('company_name')->nullable()->after('name');
            $table->string('instagram')->nullable()->after('whatsapp');
            $table->string('city')->nullable()->after('instagram');

            $table->index('city');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex(['city']);
            $table->dropColumn(['company_name', 'instagram', 'city']);
        });
    }
};
