<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive CMS columns. Media and user links carry no database foreign key (avoids SQLite table rebuilds).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->uuid('cover_media_asset_id')->nullable();
        });

        Schema::table('testimonials', function (Blueprint $table): void {
            $table->string('photo_path', 500)->nullable();
            $table->uuid('photo_media_asset_id')->nullable();
        });

        Schema::table('talent_profiles', function (Blueprint $table): void {
            $table->uuid('user_id')->nullable();
            $table->uuid('photo_media_asset_id')->nullable();
            $table->unique('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('talent_profiles', function (Blueprint $table): void {
            $table->dropUnique(['user_id']);
            $table->dropColumn(['user_id', 'photo_media_asset_id']);
        });

        Schema::table('testimonials', function (Blueprint $table): void {
            $table->dropColumn(['photo_path', 'photo_media_asset_id']);
        });

        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->dropColumn('cover_media_asset_id');
        });
    }
};
