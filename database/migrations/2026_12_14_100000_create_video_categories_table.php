<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Managed video categories. `videos.category` keeps holding the name, so it is filled from the names already in use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 100)->unique();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });

        $names = DB::table('videos')
            ->whereNull('deleted_at')
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->orderBy('category')
            ->pluck('category')
            ->unique(static fn (string $name): string => Str::lower(trim($name)))
            ->values();

        foreach ($names as $position => $name) {
            DB::table('video_categories')->insert([
                'id' => (string) Str::uuid7(),
                'name' => $name,
                'sort_order' => $position,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('video_categories');
    }
};
