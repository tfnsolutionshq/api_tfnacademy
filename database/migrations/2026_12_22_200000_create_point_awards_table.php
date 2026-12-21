<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The points ledger: one row per source event, so the same event can never pay twice (unique key). Points belong to an
 * enrolment, so every cohort has its own leaderboard. Nothing is backfilled: past work earns nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('point_awards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('enrolment_id')->constrained('enrolments')->cascadeOnDelete();
            $table->string('source_type', 30);
            $table->uuid('source_id');
            $table->unsignedInteger('points');
            $table->timestamp('awarded_at');
            $table->timestamps();

            $table->unique(['enrolment_id', 'source_type', 'source_id'], 'point_awards_source_unique');
            $table->index(['enrolment_id', 'awarded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_awards');
    }
};
