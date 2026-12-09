<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM extras: client tags, linked property, internal notes, unanswered alert,
 * and a blacklist of numbers whose messages are ignored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->json('tags')->nullable()->after('callback_note');
            // Bare id: Property is another business module (PROJECT_RULES §3).
            $table->unsignedBigInteger('property_id')->nullable()->after('tags')->index();
            $table->timestamp('blocked_at')->nullable()->after('property_id')->index();
            $table->timestamp('unanswered_alerted_at')->nullable()->after('blocked_at');
        });

        Schema::create('whatsapp_conversation_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('whatsapp_blacklist', function (Blueprint $table) {
            $table->id();
            $table->string('wa_id', 32)->unique();
            $table->string('reason', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_blacklist');
        Schema::dropIfExists('whatsapp_conversation_notes');
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropIndex(['property_id']);
            $table->dropIndex(['blocked_at']);
            $table->dropColumn(['tags', 'property_id', 'blocked_at', 'unanswered_alerted_at']);
        });
    }
};
