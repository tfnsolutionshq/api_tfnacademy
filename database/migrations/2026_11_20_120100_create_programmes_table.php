<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programmes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('category_id')
                ->constrained('programme_categories')
                ->restrictOnDelete();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('short_name');
            $table->string('icon');
            $table->string('tagline');
            $table->json('tags');
            $table->text('tools_text');
            $table->text('need_to_know');
            $table->text('able_to_do');
            $table->text('real_world_problem');
            $table->text('proof_project');
            $table->text('career_translation');
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('is_published')->default(false)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programmes');
    }
};
