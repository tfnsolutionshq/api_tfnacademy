<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the default "newest first" order of the admin lists on tables that grow with every applicant.
 * Adds nothing but indexes, so it is safe to roll back.
 */
return new class extends Migration
{
    private const INDEXES = [
        'applications' => 'applications_created_at_index',
        'payments' => 'payments_created_at_index',
        'enrolments' => 'enrolments_created_at_index',
        'media_assets' => 'media_assets_created_at_index',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $index) {
            if (! Schema::hasIndex($table, $index)) {
                Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->index('created_at', $index));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $index) {
            if (Schema::hasIndex($table, $index)) {
                Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->dropIndex($index));
            }
        }
    }
};
