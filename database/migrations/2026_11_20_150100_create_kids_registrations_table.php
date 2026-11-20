<?php

declare(strict_types=1);

use App\Enums\KidsRegistrationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kids_registrations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->string('status', 30)->default(KidsRegistrationStatus::New->value)->index();
            $table->foreignUuid('kids_programme_id')
                ->constrained('kids_programmes')
                ->restrictOnDelete();
            $table->string('parent_name');
            $table->string('child_first_name', 100);
            $table->string('email')->index();
            $table->string('phone', 20);
            $table->string('age_group', 50)->index();
            $table->timestamp('consent_at');
            $table->string('consent_version', 20);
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
        Schema::dropIfExists('kids_registrations');
    }
};
