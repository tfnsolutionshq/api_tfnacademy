<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds programme-categories.manage and grants it to the roles that manage programmes and blog categories.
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
            'name' => 'programme-categories.manage',
            'guard_name' => RolesAndPermissionsSeeder::GUARD,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['admin', 'content-manager'] as $roleName) {
            Role::query()
                ->where('name', $roleName)
                ->where('guard_name', RolesAndPermissionsSeeder::GUARD)
                ->first()
                ?->givePermissionTo('programme-categories.manage');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Intentionally left as a no-op.
    }
};
