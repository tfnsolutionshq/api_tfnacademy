<?php

declare(strict_types=1);

use App\Enums\HubBookingStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hub_bookings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->foreignUuid('space_id')
                ->constrained('hub_spaces')
                ->restrictOnDelete();
            $table->string('plan', 20)->index();
            $table->unsignedInteger('units');
            $table->unsignedInteger('guests');
            $table->unsignedInteger('seats');
            $table->date('start_date')->index();
            $table->string('start_time', 5);
            $table->date('end_date')->index();
            $table->string('end_time', 5);
            $table->unsignedBigInteger('unit_price_kobo');
            $table->unsignedBigInteger('total_kobo');
            $table->string('currency', 3)->default('NGN');
            $table->string('status', 20)->default(HubBookingStatus::Requested->value)->index();
            $table->string('name');
            $table->string('email')->index();
            $table->string('phone', 30);
            $table->text('notes')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->string('consent_version', 20)->nullable();
            $table->string('consent_ip', 45)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignUuid('confirmed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['space_id', 'status', 'start_date', 'end_date'], 'hub_bookings_overlap_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_bookings');
    }
};
