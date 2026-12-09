<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp CRM (V1): one business number per commercial, a pipeline status
 * per conversation with a scheduled callback, and the team's ready-made
 * replies ("étiquettes") that can carry photos or a video.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_numbers', function (Blueprint $table) {
            $table->id();
            // Meta's Phone Number ID (not the phone number itself).
            $table->string('phone_number_id', 64)->unique();
            $table->string('display_phone', 32)->nullable();
            $table->string('label', 80)->nullable();
            // The commercial who answers on this number: new conversations are assigned to them.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->string('business_phone_number_id', 64)->nullable()->after('wa_id');
            $table->string('crm_status', 24)->default('nouveau')->after('assigned_user_id');
            $table->timestamp('crm_status_changed_at')->nullable()->after('crm_status');
            $table->string('disqualification_reason', 30)->nullable()->after('crm_status_changed_at');
            $table->timestamp('callback_at')->nullable()->after('disqualification_reason');
            $table->string('remind_mode', 12)->nullable()->after('callback_at');
            $table->timestamp('remind_at')->nullable()->after('remind_mode');
            $table->timestamp('reminded_at')->nullable()->after('remind_at');
            $table->string('callback_note', 255)->nullable()->after('reminded_at');
            $table->index(['crm_status', 'last_message_at']);
            $table->index('remind_at');
        });

        // The same customer may write to two commercials' numbers: one thread per (customer, number).
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropUnique(['wa_id']);
            $table->unique(['wa_id', 'business_phone_number_id']);
            $table->index('wa_id');
        });

        // Existing threads all came through the single configured number.
        $current = config('services.whatsapp.phone_number_id');
        if (filled($current)) {
            DB::table('whatsapp_conversations')->whereNull('business_phone_number_id')->update(['business_phone_number_id' => (string) $current]);
        }

        Schema::create('whatsapp_quick_replies', function (Blueprint $table) {
            $table->id();
            $table->string('label', 60);
            $table->string('color', 16)->default('green');
            $table->text('body')->nullable();
            // [{kind: image|video, source: cloudinary|local, ref: string}], at most 4.
            $table->json('media')->nullable();
            // false = only its author sees it.
            $table->boolean('shared')->default(true);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_quick_replies');

        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropUnique(['wa_id', 'business_phone_number_id']);
            $table->dropIndex(['wa_id']);
            $table->unique('wa_id');
        });

        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropIndex(['crm_status', 'last_message_at']);
            $table->dropIndex(['remind_at']);
            $table->dropColumn([
                'business_phone_number_id', 'crm_status', 'crm_status_changed_at', 'disqualification_reason',
                'callback_at', 'remind_mode', 'remind_at', 'reminded_at', 'callback_note',
            ]);
        });

        Schema::dropIfExists('whatsapp_numbers');
    }
};
