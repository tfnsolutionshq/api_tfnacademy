<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programme_levels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')
                ->constrained('programmes')
                ->cascadeOnDelete();
            $table->string('kind');
            $table->unsignedInteger('sort_order')->default(1)->index();
            $table->text('prerequisites');
            $table->text('expectations');
            $table->timestamps();

            $table->unique(['programme_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_levels');
    }
};
