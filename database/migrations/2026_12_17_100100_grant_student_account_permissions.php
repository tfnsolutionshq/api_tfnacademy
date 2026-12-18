<?php

declare(strict_types=1);

use Database\Seeders\StudentAccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the student permissions and grants them to the `student` role if it exists. Additive and idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        StudentAccessSeeder::grant();
    }

    public function down(): void
    {
        // Intentionally left as a no-op.
    }
};
