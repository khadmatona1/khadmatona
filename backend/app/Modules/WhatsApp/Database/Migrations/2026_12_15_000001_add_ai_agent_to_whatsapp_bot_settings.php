<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The WhatsApp AI agent: its settings on the bot settings row, and one row
 * per paid call (Claude or speech-to-text) so the month's spend can be held
 * under the owner's cap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_bot_settings', function (Blueprint $table) {
            $table->boolean('ai_enabled')->default(false);
            $table->string('ai_model', 40)->nullable();
            $table->unsignedInteger('ai_cap_mad')->nullable();
            $table->string('ai_scope', 12)->nullable();
            $table->text('ai_instructions')->nullable();
        });

        Schema::create('whatsapp_ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->nullable()->constrained('whatsapp_conversations')->nullOnDelete();
            $table->string('kind', 12); // llm | stt
            $table->string('model', 40)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedBigInteger('cost_micro_usd')->default(0);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_ai_usage');
        Schema::table('whatsapp_bot_settings', function (Blueprint $table) {
            $table->dropColumn(['ai_enabled', 'ai_model', 'ai_cap_mad', 'ai_scope', 'ai_instructions']);
        });
    }
};
