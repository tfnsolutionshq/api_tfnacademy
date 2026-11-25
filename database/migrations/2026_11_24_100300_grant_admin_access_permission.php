<?php

declare(strict_types=1);

use Database\Seeders\AdminAccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Additive data migration: creates the `admin.access` permission and grants it to the existing staff roles.
 * Idempotent and never syncs/removes anything on existing roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        AdminAccessSeeder::grant();
    }

    public function down(): void
    {
        // Intentionally left as a no-op: revoking would lock staff out of the admin API.
    }
};
