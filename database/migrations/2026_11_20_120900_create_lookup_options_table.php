<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lookup_options', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('group')->index();
            $table->string('code');
            $table->string('label');
            $table->boolean('is_enabled')->default(true)->index();
            $table->json('metadata')->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();

            $table->unique(['group', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lookup_options');
    }
};
