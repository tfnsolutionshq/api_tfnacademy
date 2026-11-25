<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive, idempotent admin-access seeding. Never syncs (removes) permissions on existing roles.
 */
class AdminAccessSeeder extends Seeder
{
    public const PERMISSION = 'admin.access';

    /**
     * Staff roles that may use the admin API. `instructor` and `student` are deliberately excluded.
     *
     * @return list<string>
     */
    public static function staffRoles(): array
    {
        return [
            'admin',
            'admissions-officer',
            'finance-officer',
            'content-manager',
            'hr-manager',
            'hub-manager',
            'business-development',
            'support',
        ];
    }

    public static function grant(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::query()->firstOrCreate([
            'name' => self::PERMISSION,
            'guard_name' => RolesAndPermissionsSeeder::GUARD,
        ]);

        foreach (self::staffRoles() as $roleName) {
            $role = Role::query()
                ->where('name', $roleName)
                ->where('guard_name', RolesAndPermissionsSeeder::GUARD)
                ->first();

            if ($role !== null && ! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function run(): void
    {
        self::grant();
    }
}
