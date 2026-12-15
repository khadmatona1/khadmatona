<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The last customer message the AI agent has read. A message that arrives
 * while the agent is still writing its reply is newer than it, so it gets
 * its own answer instead of being skipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->unsignedBigInteger('ai_last_inbound_id')->nullable()->after('bot_prompted_at');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropColumn('ai_last_inbound_id');
        });
    }
};
