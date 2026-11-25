<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One inbox row per public form submission, pointing at the original record (which stays the source of truth).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type', 20)->index();
            $table->string('status', 20)->index();
            $table->uuidMorphs('source');
            $table->string('reference', 32)->index();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->string('subject');
            $table->json('payload');
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['source_type', 'source_id'], 'inbox_requests_source_unique');
            $table->index(['type', 'status', 'created_at']);
        });

        Schema::create('request_notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('inbox_request_id')->constrained('inbox_requests')->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_notes');
        Schema::dropIfExists('inbox_requests');
    }
};
