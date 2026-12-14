<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The AI agent answers a voice note with a voice note (ElevenLabs voice). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_bot_settings', function (Blueprint $table) {
            $table->boolean('ai_voice_replies')->default(true);
            $table->string('ai_voice_id', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_bot_settings', function (Blueprint $table) {
            $table->dropColumn(['ai_voice_replies', 'ai_voice_id']);
        });
    }
};
