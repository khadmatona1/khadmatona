<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Free Instagram posts (photo, carousel, Reel) written in the
        // back-office and published now or at a planned time. Unrelated to
        // listings, which keep social_publications.
        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('platform', 20)->default('instagram');
            $table->string('type', 20);
            $table->text('caption')->nullable();
            // [{kind: image|video, source: cloudinary|local, ref: public_id|path}]
            $table->json('media');
            $table->string('crop', 5)->default('4:5');
            $table->string('status', 20)->index();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('published_at')->nullable();
            $table->string('platform_post_id')->nullable();
            $table->string('permalink')->nullable();
            // Saved before anything else, so a retry resumes the same container.
            $table->string('platform_container_id')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('retry_count')->default(0);
            $table->timestamp('locked_at')->nullable();
            // When the job that is waiting (a Reel processing, a retry) runs next.
            $table->timestamp('next_run_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
    }
};
