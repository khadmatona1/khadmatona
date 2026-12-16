<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shop AI agent (Fertiman, Biofert...): one settings row per brand, and
 * the brand on each AI usage row so every business has its own monthly cap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_bot_settings', function (Blueprint $table) {
            $table->id();
            $table->string('brand', 30)->unique();
            $table->boolean('ai_enabled')->default(false);
            $table->string('ai_model', 40)->nullable();
            $table->unsignedInteger('ai_cap_mad')->default(300);
            $table->string('ai_scope', 10)->default('meta');
            $table->json('catalog')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('voice_replies')->default(false);
            $table->string('voice_id', 64)->nullable();
            $table->timestamps();
        });

        Schema::table('whatsapp_ai_usage', function (Blueprint $table) {
            $table->string('brand', 30)->nullable()->after('conversation_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_ai_usage', fn (Blueprint $table) => $table->dropColumn('brand'));
        Schema::dropIfExists('shop_bot_settings');
    }
};
