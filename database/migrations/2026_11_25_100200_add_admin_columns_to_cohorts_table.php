<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cohorts', function (Blueprint $table): void {
            $table->string('mode', 20)->nullable()->index();
            $table->string('venue')->nullable();
            $table->json('weekly_days')->nullable();
            $table->string('start_time', 5)->nullable();
            $table->unsignedSmallInteger('session_minutes')->nullable();
            $table->unsignedInteger('programme_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cohorts', function (Blueprint $table): void {
            $table->dropIndex(['mode']);
        });

        Schema::table('cohorts', function (Blueprint $table): void {
            $table->dropColumn(['mode', 'venue', 'weekly_days', 'start_time', 'session_minutes', 'programme_version']);
        });
    }
};
