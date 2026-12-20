<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calendar sync with Airbnb / Booking.com (iCal):
 *  - rental_properties.ical_token: secret of the export feed the platforms import;
 *  - rental_calendar_feeds: the platforms' own iCal links we import;
 *  - rental_calendar_blocks: the dates those links say are taken.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_properties', function (Blueprint $table) {
            $table->string('ical_token', 64)->nullable()->unique()->after('notes');
        });

        Schema::create('rental_calendar_feeds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_property_id')->constrained('rental_properties')->cascadeOnDelete();
            $table->string('channel', 20); // airbnb | booking | other
            $table->text('url'); // encrypted: the link carries the platform's secret
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedInteger('events_count')->default(0);
            $table->timestamps();
        });

        Schema::create('rental_calendar_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_id')->constrained('rental_calendar_feeds')->cascadeOnDelete();
            $table->unsignedBigInteger('rental_property_id');
            $table->string('uid');
            $table->date('start_date');
            $table->date('end_date'); // exclusive, like check_out_date
            $table->string('summary')->nullable();
            $table->timestamps();

            $table->unique(['feed_id', 'uid']);
            $table->index(['rental_property_id', 'start_date', 'end_date'], 'rental_blocks_property_dates_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_calendar_blocks');
        Schema::dropIfExists('rental_calendar_feeds');
        Schema::table('rental_properties', function (Blueprint $table) {
            $table->dropUnique(['ical_token']);
            $table->dropColumn('ical_token');
        });
    }
};
