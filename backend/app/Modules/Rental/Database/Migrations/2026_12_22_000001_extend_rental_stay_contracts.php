<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_stay_contracts', function (Blueprint $table) {
            // Stays entered by the team (phone, Booking.com...) have no online booking request.
            $table->unsignedBigInteger('booking_request_id')->nullable()->change();
        });

        Schema::table('rental_stay_contracts', function (Blueprint $table) {
            // contract: rental contract + ID copy. registration: guest form only (Airbnb).
            $table->string('kind', 20)->default('contract')->after('reservation_id');

            $table->string('full_name')->nullable();
            $table->string('sex', 1)->nullable();
            $table->string('birth_place')->nullable();
            $table->string('residence_country', 100)->nullable();
            $table->string('document_type', 20)->nullable();
            $table->unsignedTinyInteger('children_count')->nullable();
            $table->json('occupants')->nullable();
            $table->string('identity_document_back_path')->nullable();
            $table->timestamp('identity_purged_at')->nullable();
            $table->string('signed_ip', 45)->nullable();
            $table->string('signed_user_agent', 500)->nullable();

            $table->timestamp('opened_at')->nullable();
            $table->timestamp('whatsapp_sent_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->string('whatsapp_status', 20)->nullable();
            $table->timestamp('reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        // booking_request_id stays nullable: rows without a booking request may exist.
        Schema::table('rental_stay_contracts', function (Blueprint $table) {
            $table->dropColumn([
                'kind', 'full_name', 'sex', 'birth_place', 'residence_country', 'document_type', 'children_count',
                'occupants', 'identity_document_back_path', 'identity_purged_at', 'signed_ip', 'signed_user_agent',
                'opened_at', 'whatsapp_sent_at', 'email_sent_at', 'whatsapp_status', 'reminded_at',
            ]);
        });
    }
};
