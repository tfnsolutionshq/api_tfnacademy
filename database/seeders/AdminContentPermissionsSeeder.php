<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Additive, idempotent grants for the CMS and classroom admin endpoints on a live database.
 */
class AdminContentPermissionsSeeder extends Seeder
{
    /**
     * @return list<string>
     */
    public static function contentPermissions(): array
    {
        $permissions = [];

        foreach (['testimonials', 'faqs', 'videos'] as $resource) {
            foreach (['view-any', 'create', 'update', 'delete', 'publish'] as $action) {
                $permissions[] = "{$resource}.{$action}";
            }
        }

        return $permissions;
    }

    /**
     * @return list<string>
     */
    public static function classroomPermissions(): array
    {
        return ['classrooms.view-any', 'classrooms.post', 'classrooms.pin', 'classrooms.remove', 'classrooms.like'];
    }

    /**
     * @return list<string>
     */
    public static function newPermissions(): array
    {
        return [...self::contentPermissions(), ...self::classroomPermissions()];
    }

    /**
     * Existing permissions the website content role did not hold yet.
     *
     * @return list<string>
     */
    public static function contentManagerGaps(): array
    {
        return ['careers.view-any', 'careers.create', 'careers.update', 'careers.delete', 'talent.delete', 'talent.publish'];
    }

    public static function grant(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([...self::newPermissions(), ...self::contentManagerGaps()] as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => RolesAndPermissionsSeeder::GUARD]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $grants = [
            'admin' => self::newPermissions(),
            'content-manager' => [...self::contentPermissions(), ...self::contentManagerGaps()],
            'support' => self::classroomPermissions(),
            'admissions-officer' => self::classroomPermissions(),
        ];

        foreach ($grants as $roleName => $permissions) {
            Role::query()
                ->where('name', $roleName)
                ->where('guard_name', RolesAndPermissionsSeeder::GUARD)
                ->with('permissions')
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
