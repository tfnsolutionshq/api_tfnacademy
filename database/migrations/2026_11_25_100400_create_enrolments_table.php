<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrolments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->unique()->constrained('applications')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('programme_id')->constrained('programmes')->restrictOnDelete();
            $table->foreignUuid('cohort_id')->nullable()->constrained('cohorts')->nullOnDelete();
            $table->string('status', 20)->index();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->index(['cohort_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrolments');
    }
};
