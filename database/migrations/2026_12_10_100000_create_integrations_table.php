<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 100)->unique();
            $table->string('name', 150);
            $table->string('category', 30);
            $table->text('description')->nullable();
            $table->text('public_key')->nullable();
            // Encrypted by the model cast, so far longer than the key itself.
            $table->text('secret_key')->nullable();
            $table->string('webhook_url', 2048)->nullable();
            // Used for added providers only; built-in switches stay in `settings`.
            $table->boolean('is_enabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrations');
    }
};
