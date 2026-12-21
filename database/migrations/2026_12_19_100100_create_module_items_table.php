<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('level_module_id')->constrained('level_modules')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('title', 191);
            $table->unsignedInteger('sort_order')->default(1);
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->boolean('is_published')->default(false);
            // Video and document: an uploaded private file, or (video only) an https link. No FK, as with other media ids.
            $table->uuid('media_asset_id')->nullable();
            $table->string('external_url', 2048)->nullable();
            // Assignment.
            $table->text('instructions')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->unsignedSmallInteger('max_score')->nullable();
            // Live class.
            $table->uuid('class_session_id')->nullable();
            $table->timestamps();

            $table->index(['level_module_id', 'sort_order']);
        });

        Schema::create('item_completions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('enrolment_id')->constrained('enrolments')->cascadeOnDelete();
            $table->foreignUuid('module_item_id')->constrained('module_items')->cascadeOnDelete();
            $table->timestamp('completed_at');
            $table->timestamps();

            // The natural idempotency key: one completion per learner and item.
            $table->unique(['enrolment_id', 'module_item_id']);
        });

        Schema::create('assignment_submissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('enrolment_id')->constrained('enrolments')->cascadeOnDelete();
            $table->foreignUuid('module_item_id')->constrained('module_items')->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->string('link', 2048)->nullable();
            $table->string('status', 20)->default('submitted');
            $table->boolean('is_late')->default(false);
            $table->timestamp('submitted_at');
            $table->unsignedSmallInteger('score')->nullable();
            $table->text('feedback')->nullable();
            $table->uuid('graded_by')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();

            // One submission per learner and assignment.
            $table->unique(['enrolment_id', 'module_item_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_submissions');
        Schema::dropIfExists('item_completions');
        Schema::dropIfExists('module_items');
    }
};
