<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lead bot state per conversation: which question it is on, the answers
 * collected, where the lead came from, the Meta "free entry point" window
 * (click-to-WhatsApp ad leads: every message free until then) and how far
 * the no-answer follow-ups have gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->string('bot_step', 20)->nullable()->after('unanswered_alerted_at')->index();
            $table->json('bot_answers')->nullable()->after('bot_step');
            $table->timestamp('bot_prompted_at')->nullable()->after('bot_answers');
            $table->unsignedTinyInteger('followup_stage')->default(0)->after('bot_prompted_at');
            $table->string('lead_source', 12)->nullable()->after('followup_stage');
            $table->timestamp('free_window_until')->nullable()->after('lead_source');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropIndex(['bot_step']);
            $table->dropColumn(['bot_step', 'bot_answers', 'bot_prompted_at', 'followup_stage', 'lead_source', 'free_window_until']);
        });
    }
};
