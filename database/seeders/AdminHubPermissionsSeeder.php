<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive, idempotent grants for the hub admin endpoints on a live database.
 */
class AdminHubPermissionsSeeder extends Seeder
{
    /**
     * @return list<string>
     */
    public static function newPermissions(): array
    {
        return ['hub-bookings.create', 'hub-bookings.record-payment'];
    }

    public static function grant(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::newPermissions() as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => RolesAndPermissionsSeeder::GUARD]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()
            ->whereIn('name', ['admin', 'hub-manager'])
            ->where('guard_name', RolesAndPermissionsSeeder::GUARD)
            ->with('permissions')
            ->get()
            ->each(static fn (Role $role) => $role->givePermissionTo(self::newPermissions()));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function run(): void
    {
        self::grant();
    }
}
