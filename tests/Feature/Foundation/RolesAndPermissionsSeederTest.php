<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StudentAccessSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

test('roles and permissions seeder is idempotent and uses uuid keys', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    // The seeder also grants the student permissions, which stay out of the staff catalogue.
    $expectedPermissions = [...RolesAndPermissionsSeeder::permissions(), ...StudentAccessSeeder::permissions()];
    $expectedRoles = array_keys(RolesAndPermissionsSeeder::roles());

    expect(Permission::query()->count())->toBe(count($expectedPermissions))
        ->and(Role::query()->count())->toBe(count($expectedRoles));

    $sampleRole = Role::query()->where('name', 'admin')->firstOrFail();
    $samplePermission = Permission::query()->where('name', 'applications.view')->firstOrFail();

    expect(Str::isUuid((string) $sampleRole->id))->toBeTrue()
        ->and(Str::isUuid((string) $samplePermission->id))->toBeTrue()
        ->and($sampleRole->hasPermissionTo('applications.view'))->toBeTrue()
        ->and($sampleRole->hasPermissionTo('roles.create'))->toBeFalse()
        ->and($sampleRole->hasPermissionTo('users.assign-roles'))->toBeFalse()
        ->and($sampleRole->hasPermissionTo('settings.update'))->toBeFalse();
});

test('super-admin bypasses all gate and permission checks without explicit permission assignments', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    $regularUser = User::factory()->create();

    expect(Str::isUuid((string) $superAdmin->id))->toBeTrue()
        ->and(Role::findByName('super-admin', 'web')->permissions)->toHaveCount(0)
        ->and(Gate::forUser($superAdmin)->allows('applications.view'))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('any.future.permission'))->toBeTrue()
        ->and(Gate::forUser($regularUser)->allows('applications.view'))->toBeFalse();
});

test('database seeder creates initial super-admin from config without overwriting existing user', function (): void {
    config()->set('tfn.initial_super_admin.email', 'founder@tfnacademy.com');
    config()->set('tfn.initial_super_admin.password', 'VeryStrongPass#2026');

    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->where('email', 'founder@tfnacademy.com')->first();

    expect($admin)->not->toBeNull()
        ->and($admin?->hasRole('super-admin'))->toBeTrue();

    $admin?->update(['name' => 'Custom Founder Name']);

    $this->seed(DatabaseSeeder::class);

    expect($admin?->fresh()?->name)->toBe('Custom Founder Name')
        ->and(User::query()->where('email', 'founder@tfnacademy.com')->count())->toBe(1);
});

test('database seeder fails loudly outside local when initial super-admin credentials are missing', function (): void {
    config()->set('tfn.initial_super_admin.email', '');
    config()->set('tfn.initial_super_admin.password', '');

    expect(fn () => $this->seed(DatabaseSeeder::class))
        ->toThrow(RuntimeException::class);
});
