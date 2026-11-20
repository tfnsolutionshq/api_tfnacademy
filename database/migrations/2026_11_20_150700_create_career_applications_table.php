<?php

declare(strict_types=1);

use App\Enums\CareerApplicationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('career_applications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->string('status', 30)->default(CareerApplicationStatus::New->value)->index();
            // Career roles table arrives in Stage 5; store role_code as string now and link later.
            $table->string('role_code', 50)->index();
            $table->string('name');
            $table->string('email')->index();
            $table->string('phone', 30);
            $table->string('link', 500)->nullable();
            $table->string('cv_path', 500)->nullable();
            $table->text('message');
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
        Schema::dropIfExists('career_applications');
    }
};
