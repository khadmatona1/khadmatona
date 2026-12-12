<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Leads pubs" call list: instant-form answers kept on the prospect, plus the
 * call follow-up (attempts, last call, callback date) and when it was assigned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads_prospects', function (Blueprint $table) {
            $table->string('form_id')->nullable()->after('channel');
            $table->json('form_answers')->nullable()->after('form_id');
            $table->unsignedSmallInteger('call_attempts')->default(0)->after('status');
            $table->timestamp('last_call_at')->nullable()->after('call_attempts');
            $table->timestamp('callback_at')->nullable()->after('last_call_at');
            $table->timestamp('assigned_at')->nullable()->after('assigned_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('ads_prospects', function (Blueprint $table) {
            $table->dropColumn(['form_id', 'form_answers', 'call_attempts', 'last_call_at', 'callback_at', 'assigned_at']);
        });
    }
};
