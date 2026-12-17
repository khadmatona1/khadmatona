<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_orders', function (Blueprint $table) {
            $table->id();
            $table->string('product');
            $table->string('product_name');
            $table->string('brand')->nullable();
            $table->unsignedInteger('unit_price');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedInteger('total');
            $table->string('full_name');
            $table->string('phone', 30);
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->string('status')->default('new');
            $table->text('note')->nullable();
            $table->unsignedSmallInteger('call_attempts')->default(0);
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('tracking')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['phone', 'product']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_orders');
    }
};
