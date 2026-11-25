<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive, idempotent grants for the programmes/cohorts/sessions admin endpoints on a live database.
 */
class AdminCohortPermissionsSeeder extends Seeder
{
    /**
     * @return list<string>
     */
    public static function newPermissions(): array
    {
        return [
            'enrolments.view-any',
            'sessions.view-any',
            'sessions.view',
            'sessions.create',
            'sessions.update',
            'sessions.delete',
            'sessions.record-attendance',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function grants(): array
    {
        return [
            'admin' => self::newPermissions(),
            'admissions-officer' => [
                'programmes.view-any',
                'programmes.view',
                'cohorts.create',
                'cohorts.update',
                'cohorts.manage-seats',
                'enrolments.view-any',
                'sessions.view-any',
                'sessions.view',
                'sessions.create',
                'sessions.update',
                'sessions.record-attendance',
            ],
        ];
    }

    public static function grant(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $names = array_unique(array_merge(self::newPermissions(), ...array_values(self::grants())));

        foreach ($names as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => RolesAndPermissionsSeeder::GUARD]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::grants() as $roleName => $permissions) {
            Role::query()
                ->where('name', $roleName)
                ->where('guard_name', RolesAndPermissionsSeeder::GUARD)
                ->first()
                ?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function run(): void
    {
        self::grant();
    }
}
