<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive, idempotent grants for the admissions/scholarship admin endpoints (Stage 3).
 */
class AdminAdmissionsPermissionsSeeder extends Seeder
{
    /**
     * @return list<string>
     */
    public static function newPermissions(): array
    {
        return [
            'payments.record-cash',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function grants(): array
    {
        return [
            'admin' => self::newPermissions(),
            'finance-officer' => [
                'payments.record-cash',
                'applications.view-any',
                'applications.view',
            ],
            'admissions-officer' => [
                'applications.view-any',
                'applications.view',
                'applications.update',
                'applications.change-status',
                'scholarships.view-any',
                'scholarships.view',
                'scholarship-applications.view-any',
                'scholarship-applications.view',
                'scholarship-applications.review',
                'scholarship-applications.decide',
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
