<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The lead bot's settings the owner edits from the dashboard (one row):
 * on/off and hours (null = the .env default), the texts it sends (only the
 * ones changed; the rest use LeadBotScript), and an optional PDF (catalogue,
 * offers...) sent to the customer with the bot's thank-you. The PDF is kept
 * in the database so it survives redeploys and WhatsApp can download it from
 * a public, unguessable URL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_bot_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->nullable();
            $table->string('hours', 12)->nullable();
            $table->json('texts')->nullable();
            $table->boolean('pdf_send')->default(true);
            $table->string('pdf_caption', 500)->nullable();
            $table->string('pdf_name', 120)->nullable();
            $table->unsignedInteger('pdf_size')->nullable();
            $table->string('pdf_token', 64)->nullable()->unique();
            $table->timestamps();
        });

        // The file itself, apart from the settings row so reading settings never loads it.
        Schema::create('whatsapp_bot_files', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->binary('content');
            $table->timestamps();
        });

        // BLOB is 64 KB on MySQL: a catalogue needs LONGBLOB.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE whatsapp_bot_files MODIFY content LONGBLOB NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_bot_files');
        Schema::dropIfExists('whatsapp_bot_settings');
    }
};
