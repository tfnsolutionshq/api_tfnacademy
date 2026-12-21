<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The one shared scholarship aptitude test: multiple choice, edited by staff.
        Schema::create('aptitude_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->text('prompt');
            // A list of option texts, in staff order. Exactly one is correct.
            $table->json('options');
            $table->unsignedTinyInteger('correct_index');
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();

            $table->index('sort_order');
        });

        Schema::create('aptitude_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->constrained('applications')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 20)->default('in_progress');
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('auto_submitted')->default(false);
            // What this attempt was shown, with the correct answers. Never sent while in progress.
            $table->json('snapshot');
            $table->unsignedSmallInteger('question_count');
            $table->unsignedSmallInteger('correct_count')->nullable();
            // Whole-number score (rounded down), as admin records it, and the pass mark in force when it started.
            $table->unsignedTinyInteger('score')->nullable();
            $table->unsignedTinyInteger('pass_mark');
            $table->boolean('passed')->nullable();
            $table->timestamps();

            // Attempt numbers are unique per application (the backstop to the application row lock).
            $table->unique(['application_id', 'number'], 'aptitude_attempts_number_unique');
            $table->index(['status', 'expires_at']);
        });

        Schema::create('aptitude_attempt_answers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('aptitude_attempt_id')->constrained('aptitude_attempts')->cascadeOnDelete();
            $table->uuid('question_id');
            $table->unsignedTinyInteger('position');
            $table->timestamp('answered_at');
            $table->timestamps();

            $table->unique(['aptitude_attempt_id', 'question_id'], 'aptitude_answers_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aptitude_attempt_answers');
        Schema::dropIfExists('aptitude_attempts');
        Schema::dropIfExists('aptitude_questions');
    }
};
