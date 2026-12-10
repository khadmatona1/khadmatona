<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every contract filled from a template: its values stay as JSON so a
        // template can gain fields without a migration. The dates the alerts
        // need are copied into real columns.
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->string('verification_code', 20)->unique();
            $table->string('template', 40)->index();
            $table->string('language', 2)->default('fr');
            $table->string('status', 20)->default('draft')->index();
            $table->json('data');
            $table->foreignId('property_id')->nullable()->constrained('properties')->nullOnDelete();
            $table->foreignId('commercial_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable()->index();
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('signed_via', 10)->nullable();
            $table->string('scan_path')->nullable();
            $table->unsignedBigInteger('financial_entry_id')->nullable();
            $table->json('alerts_sent')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['commercial_id', 'created_at']);
            $table->index(['property_id', 'template']);
        });

        // One remote-signing link per party.
        Schema::create('contract_signers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->string('slot', 4);
            $table->string('name')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('channel', 12)->nullable();
            $table->text('token');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('opened_at')->nullable();
            $table->unsignedInteger('open_count')->default(0);
            $table->timestamp('signed_at')->nullable();
            $table->string('signature_path')->nullable();
            $table->json('identity_paths')->nullable();
            $table->string('signed_ip', 45)->nullable();
            $table->string('signed_user_agent', 500)->nullable();
            $table->timestamps();
            $table->unique(['contract_id', 'slot']);
        });

        // The property file: identity papers, title deeds, signed scans...
        Schema::create('contract_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained('properties')->cascadeOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 20);
            $table->string('label');
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['property_id', 'category']);
        });

        // Agency header printed on every contract (RC, ICE...), editable by the admin.
        Schema::create('contract_settings', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_settings');
        Schema::dropIfExists('contract_documents');
        Schema::dropIfExists('contract_signers');
        Schema::dropIfExists('contracts');
    }
};
