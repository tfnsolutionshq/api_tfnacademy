<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds integrations.manage and grants it to `admin` (super-admin passes through the gate).
 * Additive and idempotent; existing role permissions are not re-synced.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->firstOrCreate([
            'name' => 'integrations.manage',
            'guard_name' => RolesAndPermissionsSeeder::GUARD,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()
            ->where('name', 'admin')
            ->where('guard_name', RolesAndPermissionsSeeder::GUARD)
            ->first()
            ?->givePermissionTo('integrations.manage');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Intentionally left as a no-op.
    }
};
