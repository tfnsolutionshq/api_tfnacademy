<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hub_prices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('space_id')
                ->constrained('hub_spaces')
                ->cascadeOnDelete();
            $table->string('plan', 20);
            $table->unsignedBigInteger('price_kobo');
            $table->string('currency', 3)->default('NGN');
            $table->timestamps();

            $table->unique(['space_id', 'plan']);
            $table->index('plan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_prices');
    }
};
