<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AdminAdmissionsPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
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

/**
 * Seed roles and permissions once per test database.
 */
function seedRolesAndPermissions(): void
{
    if (Role::query()->doesntExist()) {
        app(RolesAndPermissionsSeeder::class)->run();
        AdminAdmissionsPermissionsSeeder::grant();
    }
}

/**
 * Create a user holding a seeded role (does not authenticate).
 *
 * @param  array<string, mixed>  $attributes
 */
function userWithRole(string $role, array $attributes = []): User
{
    seedRolesAndPermissions();

    $user = User::factory()->create($attributes);
    $user->assignRole($role);

    return $user;
}

/**
 * Create a user with a seeded role and authenticate as them through Sanctum.
 */
function actingAsRole(string $role): User
{
    $user = userWithRole($role);

    Sanctum::actingAs($user, ['*']);

    return $user;
}

/**
 * A real personal access token (for tests that exercise token revocation).
 */
function tokenFor(User $user): string
{
    return $user->createToken('test')->plainTextToken;
}

/**
 * Admin routes under test (the signed download route is excluded; it is covered in FilesTest).
 *
 * @return Collection<int, Route>
 */
function adminRoutes(): Collection
{
    return collect(Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->filter(
        static fn (Route $route): bool => str_starts_with((string) $route->getName(), 'admin.')
            && $route->getName() !== 'admin.files.download',
    )->values();
}

/**
 * Number of audit rows for an action (optionally by actor).
 */
function auditCount(string $action, ?string $actorId = null): int
{
    return AuditLog::query()
        ->where('action', $action)
        ->when($actorId !== null, fn ($q) => $q->where('actor_id', $actorId))
        ->count();
}
