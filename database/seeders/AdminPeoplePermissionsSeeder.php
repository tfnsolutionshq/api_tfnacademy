<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive, idempotent grants for the student and facilitator admin endpoints on a live database.
 */
class AdminPeoplePermissionsSeeder extends Seeder
{
    /**
     * @return list<string>
     */
    public static function newPermissions(): array
    {
        return [
            'students.view-any',
            'students.view',
            'students.create',
            'students.update',
            'facilitators.view-any',
            'facilitators.view',
            'facilitators.create',
            'facilitators.update',
        ];
    }

    public static function grant(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::newPermissions() as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => RolesAndPermissionsSeeder::GUARD]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $roles = Role::query()->where('guard_name', RolesAndPermissionsSeeder::GUARD)->with('permissions')->get();

        foreach ($roles as $role) {
            if (in_array($role->name, ['admin', 'admissions-officer'], true)) {
                $role->givePermissionTo(self::newPermissions());

                continue;
            }

            // The facilitator list used to need only `cohorts.update`; staff roles that had it keep it.
            $held = $role->permissions->pluck('name');

            if ($held->contains('admin.access') && $held->contains('cohorts.update')) {
                $role->givePermissionTo(['facilitators.view-any', 'facilitators.view']);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function run(): void
    {
        self::grant();
    }
}
