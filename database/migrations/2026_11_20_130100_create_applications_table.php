<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->string('type', 20)->index();
            $table->string('status', 30)->default(ApplicationStatus::Submitted->value)->index();
            $table->foreignUuid('programme_id')
                ->constrained('programmes')
                ->restrictOnDelete();
            $table->foreignUuid('cohort_id')
                ->nullable()
                ->constrained('cohorts')
                ->nullOnDelete();
            $table->foreignUuid('scholarship_id')
                ->nullable()
                ->constrained('scholarships')
                ->restrictOnDelete();
            $table->string('starting_point', 30);
            $table->string('name');
            $table->string('gender', 50);
            $table->date('dob');
            $table->string('guardian_name')->nullable();
            $table->string('guardian_phone', 20)->nullable();
            $table->string('email')->index();
            $table->string('phone', 20);
            $table->string('whatsapp', 20);
            $table->string('state', 100);
            $table->string('address', 500);
            $table->string('education_level', 100);
            $table->string('current_status', 100);
            $table->string('heard_about', 100)->nullable();
            $table->string('environment', 30);
            $table->timestamp('consent_at');
            $table->string('consent_version', 20);
            $table->string('consent_ip', 45)->nullable();
            $table->string('status_token_hash', 64);
            $table->timestamp('submitted_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['programme_id', 'status']);
            $table->index(['type', 'status']);
            $table->index(['email', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
