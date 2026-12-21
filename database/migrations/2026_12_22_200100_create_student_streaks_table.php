<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A learner's streak of consecutive learning days. A day is a calendar day in the academy timezone (Africa/Lagos).
 * One row per learner, across cohorts. Nothing is backfilled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_streaks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('current_streak')->default(0);
            $table->unsignedInteger('longest_streak')->default(0);
            $table->date('last_activity_date')->nullable()->index();
            $table->date('reached_seven_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_streaks');
    }
};
