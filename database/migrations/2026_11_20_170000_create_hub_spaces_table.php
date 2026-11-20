<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hub_spaces', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 50)->unique();
            $table->string('name');
            $table->unsignedInteger('capacity');
            $table->text('description');
            $table->json('features');
            $table->boolean('price_per_seat')->default(false);
            $table->string('icon', 50);
            $table->string('badge')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_spaces');
    }
};
