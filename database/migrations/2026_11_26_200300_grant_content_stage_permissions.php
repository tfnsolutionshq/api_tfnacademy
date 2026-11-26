<?php

declare(strict_types=1);

use Database\Seeders\AdminContentPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Additive data migration for the CMS and classroom permissions. Never removes grants.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        AdminContentPermissionsSeeder::grant();
    }

    public function down(): void
    {
        // Intentionally left as a no-op: grants may have been relied on or customised since.
    }
};
