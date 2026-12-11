<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Several commercials can work the same WhatsApp number (e.g. the ads
 * number shared by Amina and Loubna): every member sees and answers all of
 * that number's conversations, not only those assigned to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_number_members', function (Blueprint $table) {
            $table->foreignId('whatsapp_number_id')->constrained('whatsapp_numbers')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['whatsapp_number_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_number_members');
    }
};
