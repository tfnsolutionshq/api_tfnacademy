<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive, idempotent grants for reviewing and grading assignment submissions on a live database.
 * Content authoring reuses the existing `programmes.*` permissions.
 */
class AdminLearningPermissionsSeeder extends Seeder
{
    /**
     * @return list<string>
     */
    public static function newPermissions(): array
    {
        return ['assignments.view-any', 'assignments.grade'];
    }

    public static function grant(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::newPermissions() as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => RolesAndPermissionsSeeder::GUARD]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // The roles that already work in classrooms.
        Role::query()
            ->whereIn('name', ['admin', 'admissions-officer', 'support'])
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
