<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programmes', function (Blueprint $table): void {
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_kids')->default(false)->index();
            $table->boolean('show_price')->default(true);
            $table->unsignedBigInteger('price_override_kobo')->nullable();
            // No database FK: adding one would force a table rebuild on SQLite. Integrity is enforced in the app.
            $table->uuid('syllabus_media_asset_id')->nullable();
        });

        DB::table('programmes')->where('is_published', true)->update(['status' => 'published']);
    }

    public function down(): void
    {
        Schema::table('programmes', function (Blueprint $table): void {
            $table->dropIndex(['status']);
            $table->dropIndex(['is_kids']);
        });

        Schema::table('programmes', function (Blueprint $table): void {
            $table->dropColumn(['status', 'version', 'is_kids', 'show_price', 'price_override_kobo', 'syllabus_media_asset_id']);
        });
    }
};
