<?php

declare(strict_types=1);

use App\Enums\BlogPostStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 160)->unique();
            $table->string('title');
            $table->text('excerpt');
            $table->foreignUuid('category_id')
                ->constrained('blog_categories')
                ->restrictOnDelete();
            $table->json('body');
            $table->string('cover_path', 500)->nullable();
            $table->string('cover_icon', 60)->nullable();
            $table->string('status', 20)->default(BlogPostStatus::Draft->value)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->string('author_name', 150);
            $table->unsignedInteger('read_time')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_posts');
    }
};
