<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A number can now come through a BSP (YCloud or 360dialog, used for
 * "coexistence" with the WhatsApp Business app on the phone) instead of
 * Meta's Cloud API directly. Each such number has its own API key
 * (encrypted) and its own secret webhook URL token. For 360dialog the Phone
 * Number ID is learned from the first webhook, so it may be empty until then.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_numbers', function (Blueprint $table) {
            $table->string('provider', 20)->default('meta')->after('id');
            $table->text('api_key')->nullable()->after('provider');
            $table->string('webhook_token', 64)->nullable()->unique()->after('api_key');
            // YCloud: the webhook endpoint we created and its signing secret (encrypted).
            $table->string('webhook_endpoint_id', 64)->nullable()->after('webhook_token');
            $table->text('webhook_secret')->nullable()->after('webhook_endpoint_id');
            $table->timestamp('webhook_configured_at')->nullable()->after('webhook_token');
            $table->string('webhook_error', 255)->nullable()->after('webhook_configured_at');
            $table->timestamp('last_webhook_at')->nullable()->after('webhook_error');
        });

        Schema::table('whatsapp_numbers', function (Blueprint $table) {
            $table->string('phone_number_id', 64)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_numbers', function (Blueprint $table) {
            $table->dropUnique(['webhook_token']);
            $table->dropColumn(['provider', 'api_key', 'webhook_token', 'webhook_endpoint_id', 'webhook_secret', 'webhook_configured_at', 'webhook_error', 'last_webhook_at']);
        });
    }
};
