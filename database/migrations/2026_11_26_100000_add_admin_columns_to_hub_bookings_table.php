<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive. No foreign keys on the new columns (avoids a SQLite table rebuild).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hub_bookings', function (Blueprint $table): void {
            $table->timestamp('paid_at')->nullable()->index();
            $table->string('payment_method', 20)->nullable();
            $table->uuid('paid_by')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            // Set only when staff made the booking.
            $table->uuid('created_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hub_bookings', function (Blueprint $table): void {
            $table->dropIndex(['paid_at']);
            $table->dropColumn(['paid_at', 'payment_method', 'paid_by', 'checked_in_at', 'completed_at', 'cancel_reason', 'created_by']);
        });
    }
};
