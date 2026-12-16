<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-commerce COD orders (Fertiman, Biofert...): taken by the WhatsApp bot,
 * the landing page or a staff member, confirmed by staff, then shipped with
 * Ameex. The attribution columns feed Meta's Conversions API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_orders', function (Blueprint $table) {
            $table->id();
            $table->string('brand', 30)->index();
            $table->string('source', 30)->default('whatsapp');
            $table->string('status', 20)->default('nouveau');
            $table->string('customer_name', 120)->nullable();
            $table->string('phone', 20)->index();
            $table->string('city', 80)->nullable();
            $table->string('address', 500)->nullable();
            $table->json('items')->nullable();
            $table->unsignedInteger('total_mad')->default(0);
            $table->text('notes')->nullable();
            $table->string('ameex_code', 60)->nullable();
            $table->unsignedBigInteger('conversation_id')->nullable()->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            // Attribution (Meta CAPI / UTM), filled by the landing page or the CTWA referral.
            $table->json('attribution')->nullable();

            $table->unsignedTinyInteger('call_attempts')->default(0);
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['brand', 'status']);
        });

        Schema::table('whatsapp_numbers', function (Blueprint $table) {
            // null = Khadmatona (real estate); otherwise the shop brand the number sells.
            $table->string('brand', 30)->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_numbers', fn (Blueprint $table) => $table->dropColumn('brand'));
        Schema::dropIfExists('shop_orders');
    }
};
