<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per order and Meta event sent (Lead, Purchase), so an event is never sent twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_meta_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_order_id');
            $table->string('event_name', 40);
            $table->string('event_id', 80);
            $table->string('action_source', 40);
            $table->unsignedInteger('value_mad')->nullable();
            $table->boolean('ok')->default(false);
            $table->text('response')->nullable();
            $table->timestamps();

            $table->unique(['shop_order_id', 'event_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_meta_events');
    }
};
