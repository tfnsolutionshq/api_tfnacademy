<?php

declare(strict_types=1);

use App\Enums\CorporateRequestStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('corporate_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->string('status', 30)->default(CorporateRequestStatus::New->value)->index();
            $table->string('organisation');
            $table->string('industry', 150);
            $table->string('team_size', 100);
            $table->json('training_areas');
            $table->string('delivery_preference', 20)->index();
            $table->string('contact_name');
            $table->string('email')->index();
            $table->string('phone', 30);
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
        Schema::dropIfExists('corporate_requests');
    }
};
