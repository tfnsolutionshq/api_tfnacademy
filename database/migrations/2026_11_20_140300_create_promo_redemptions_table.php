<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_redemptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('promo_code_id')
                ->constrained('promo_codes')
                ->restrictOnDelete();
            $table->foreignUuid('payment_id')
                ->unique()
                ->constrained('payments')
                ->cascadeOnDelete();
            $table->foreignUuid('application_id')
                ->constrained('applications')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('discount_kobo');
            $table->timestamp('redeemed_at');
            $table->timestamps();

            $table->index(['promo_code_id', 'application_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_redemptions');
    }
};
