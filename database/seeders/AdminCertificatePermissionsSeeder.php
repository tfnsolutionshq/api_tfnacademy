<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive, idempotent grants for the certificate admin endpoints on a live database.
 */
class AdminCertificatePermissionsSeeder extends Seeder
{
    /**
     * @return list<string>
     */
    public static function newPermissions(): array
    {
        return ['certificates.assess', 'certificates.manage-rules'];
    }

    public static function grant(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::newPermissions() as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => RolesAndPermissionsSeeder::GUARD]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // `admin` already holds view/issue/revoke; super-admin needs nothing.
        Role::query()
            ->where('name', 'admin')
            ->where('guard_name', RolesAndPermissionsSeeder::GUARD)
            ->first()
            ?->givePermissionTo(self::newPermissions());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function run(): void
    {
        self::grant();
    }
}
