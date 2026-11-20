<?php

declare(strict_types=1);

use App\Enums\ConsultationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->string('status', 30)->default(ConsultationStatus::New->value)->index();
            $table->string('name');
            $table->string('company');
            $table->string('email')->index();
            $table->string('phone', 30);
            $table->string('need', 150)->index();
            $table->string('engagement_type', 100);
            $table->string('budget_range', 100);
            $table->text('message');
            // Talent table is built in Stage 5; foreign key constraint will be added then.
            $table->uuid('talent_id')->nullable()->index();
            $table->string('talent_code', 30)->nullable()->index();
            $table->timestamp('consent_at')->nullable();
            $table->string('consent_version', 20)->nullable();
            $table->string('consent_ip', 45)->nullable();
            $table->foreignUuid('assigned_to')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_requests');
    }
};
