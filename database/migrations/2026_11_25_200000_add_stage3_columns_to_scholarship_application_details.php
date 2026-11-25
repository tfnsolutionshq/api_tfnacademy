<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive Stage 3 columns on scholarship_application_details.
 * Snapshots the pass mark at record time so later changes don't affect old results.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scholarship_application_details', function (Blueprint $table): void {
            $table->timestamp('test_recorded_at')->nullable()->after('test_link_sent_at');
            $table->unsignedTinyInteger('test_pass_mark')->nullable()->after('test_score');
            $table->unsignedTinyInteger('awarded_percent')->nullable()->after('test_pass_mark');
            $table->unsignedBigInteger('awarded_value_kobo')->nullable()->after('awarded_percent');
        });
    }

    public function down(): void
    {
        Schema::table('scholarship_application_details', function (Blueprint $table): void {
            $table->dropColumn(['test_recorded_at', 'test_pass_mark', 'awarded_percent', 'awarded_value_kobo']);
        });
    }
};
