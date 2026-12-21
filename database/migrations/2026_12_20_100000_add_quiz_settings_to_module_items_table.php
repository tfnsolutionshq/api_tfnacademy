<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module_items', function (Blueprint $table): void {
            // Quiz settings. All empty for other item types.
            $table->unsignedSmallInteger('time_limit_minutes')->nullable();
            $table->unsignedTinyInteger('pass_percent')->nullable();
            $table->unsignedTinyInteger('max_attempts')->nullable();
            $table->boolean('allow_review')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('module_items', function (Blueprint $table): void {
            $table->dropColumn(['time_limit_minutes', 'pass_percent', 'max_attempts', 'allow_review']);
        });
    }
};
