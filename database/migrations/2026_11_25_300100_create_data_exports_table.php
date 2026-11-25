<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_exports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type', 30)->index();
            $table->string('status', 20)->index();
            $table->json('parameters')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->foreignUuid('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_exports');
    }
};
