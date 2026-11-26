<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A cohort is its own classroom, so posts hang directly off the cohort.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cohort_id')->constrained('cohorts')->cascadeOnDelete();
            $table->uuid('parent_id')->nullable()->index();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20)->index();
            $table->text('body');
            $table->boolean('posted_as_admin')->default(false);
            $table->uuid('attachment_media_asset_id')->nullable()->index();
            $table->timestamp('pinned_at')->nullable();
            $table->uuid('pinned_by')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->uuid('removed_by')->nullable();
            $table->string('remove_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['cohort_id', 'pinned_at', 'created_at']);
        });

        Schema::create('classroom_likes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('classroom_post_id')->constrained('classroom_posts')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['classroom_post_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_likes');
        Schema::dropIfExists('classroom_posts');
    }
};
