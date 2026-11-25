<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive Stage 4 columns.
 * payments.base_fee_kobo / discount_lines: order snapshot (full fee and every deduction), never recomputed.
 * promo_redemptions.released_at: a use given back because its payment failed or expired.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('base_fee_kobo')->nullable();
            $table->json('discount_lines')->nullable();
        });

        Schema::table('promo_redemptions', function (Blueprint $table): void {
            $table->timestamp('released_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['base_fee_kobo', 'discount_lines']);
        });

        Schema::table('promo_redemptions', function (Blueprint $table): void {
            $table->dropColumn('released_at');
        });
    }
};
