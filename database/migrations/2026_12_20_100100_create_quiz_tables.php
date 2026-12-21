<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('module_item_id')->constrained('module_items')->cascadeOnDelete();
            $table->text('prompt');
            // A list of option texts, in staff order. Exactly one is correct.
            $table->json('options');
            $table->unsignedTinyInteger('correct_index');
            $table->text('explanation')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();

            $table->index(['module_item_id', 'sort_order']);
        });

        Schema::create('quiz_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('enrolment_id')->constrained('enrolments')->cascadeOnDelete();
            $table->foreignUuid('module_item_id')->constrained('module_items')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 20)->default('in_progress');
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('auto_submitted')->default(false);
            // What this attempt was shown, with the correct answers and the shuffled option order. Never sent while in progress.
            $table->json('snapshot');
            $table->unsignedSmallInteger('question_count');
            $table->unsignedSmallInteger('correct_count')->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedTinyInteger('pass_percent');
            $table->boolean('passed')->nullable();
            $table->timestamps();

            // Attempt numbers are unique per learner and quiz (the backstop to the enrolment lock).
            $table->unique(['enrolment_id', 'module_item_id', 'number'], 'quiz_attempts_number_unique');
            $table->index(['status', 'expires_at']);
            $table->index(['enrolment_id', 'passed']);
        });

        Schema::create('quiz_attempt_answers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('quiz_attempt_id')->constrained('quiz_attempts')->cascadeOnDelete();
            // The question's id as it was when the attempt started (the question may have been edited or deleted since).
            $table->uuid('question_id');
            $table->unsignedTinyInteger('position');
            $table->timestamp('answered_at');
            $table->timestamps();

            $table->unique(['quiz_attempt_id', 'question_id'], 'quiz_answers_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_attempt_answers');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quiz_questions');
    }
};
