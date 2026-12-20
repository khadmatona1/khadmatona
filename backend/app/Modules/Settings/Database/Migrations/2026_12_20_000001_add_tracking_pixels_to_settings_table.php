<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            // Public ids loaded by the public site (Meta Pixel, TikTok Pixel).
            $table->string('meta_pixel_id', 32)->nullable()->after('social_whatsapp');
            $table->string('tiktok_pixel_id', 32)->nullable()->after('meta_pixel_id');
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['meta_pixel_id', 'tiktok_pixel_id']);
        });
    }
};
