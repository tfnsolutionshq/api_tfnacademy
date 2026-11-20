<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('level_modules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_level_id')
                ->constrained('programme_levels')
                ->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(1)->index();
            $table->string('name');
            $table->text('description');
            $table->boolean('is_capstone')->default(false);
            $table->boolean('is_certification_prep')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('level_modules');
    }
};
