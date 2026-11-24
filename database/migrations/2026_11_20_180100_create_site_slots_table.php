<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_slots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slot_key', 100)->unique();
            $table->string('label')->nullable();
            $table->string('section', 50)->nullable()->index();
            $table->foreignUuid('media_asset_id')
                ->nullable()
                ->constrained('media_assets')
                ->nullOnDelete();
            $table->string('alt_text')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_slots');
    }
};
