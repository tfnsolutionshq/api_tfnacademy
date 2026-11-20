<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/**
 * Create and authenticate a user holding the given permission(s) via Sanctum.
 *
 * @param  string|list<string>  $permissions
 */
function actingAsUserWithPermission(string|array $permissions, ?User $user = null): User
{
    $user ??= User::factory()->create();
    $permissionList = is_array($permissions) ? $permissions : [$permissions];

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach ($permissionList as $permissionName) {
        $permission = Permission::query()->firstOrCreate([
            'name' => $permissionName,
            'guard_name' => RolesAndPermissionsSeeder::GUARD,
        ]);

        $user->givePermissionTo($permission);
    }

    Sanctum::actingAs($user, ['*']);

    return $user;
}

/**
 * Create and authenticate a super-admin user via Sanctum without assigning explicit permissions.
 */
function actingAsSuperAdmin(?User $user = null): User
{
    $user ??= User::factory()->create();

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $role = Role::query()->firstOrCreate([
        'name' => 'super-admin',
        'guard_name' => RolesAndPermissionsSeeder::GUARD,
    ]);

    $user->assignRole($role);

    Sanctum::actingAs($user, ['*']);

    return $user;
}
