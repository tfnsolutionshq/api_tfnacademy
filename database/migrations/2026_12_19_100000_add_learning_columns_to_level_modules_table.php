<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('level_modules', function (Blueprint $table): void {
            // Nothing is visible to students until staff publish it, so existing curriculum modules default to hidden.
            $table->boolean('is_published')->default(false)->after('is_certification_prep');
            // Opens at the cohort start date + (week - 1) * 7 days. Null = open from the first day.
            $table->unsignedSmallInteger('unlock_week')->nullable()->after('is_published');
        });
    }

    public function down(): void
    {
        Schema::table('level_modules', function (Blueprint $table): void {
            $table->dropColumn(['is_published', 'unlock_week']);
        });
    }
};
