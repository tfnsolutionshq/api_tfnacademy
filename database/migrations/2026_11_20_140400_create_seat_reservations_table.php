<?php

declare(strict_types=1);

use App\Enums\SeatReservationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cohort_id')
                ->constrained('cohorts')
                ->restrictOnDelete();
            $table->foreignUuid('application_id')
                ->constrained('applications')
                ->cascadeOnDelete();
            $table->foreignUuid('payment_id')
                ->nullable()
                ->constrained('payments')
                ->nullOnDelete();
            $table->string('status', 20)->default(SeatReservationStatus::Held->value)->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['cohort_id', 'status']);
            $table->index(['application_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_reservations');
    }
};
