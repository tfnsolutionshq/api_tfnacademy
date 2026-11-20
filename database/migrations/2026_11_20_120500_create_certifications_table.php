<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('programme_certification', function (Blueprint $table): void {
            $table->foreignUuid('programme_id')
                ->constrained('programmes')
                ->cascadeOnDelete();
            $table->foreignUuid('certification_id')
                ->constrained('certifications')
                ->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0)->index();

            $table->primary(['programme_id', 'certification_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_certification');
        Schema::dropIfExists('certifications');
    }
};
