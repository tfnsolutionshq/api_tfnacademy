<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Role;

test('permission matrix lists areas and each role level', function (): void {
    actingAsRole('super-admin');

    $response = $this->getJson('/api/v1/admin/permission-matrix')->assertOk();

    $areas = collect($response->json('data.areas'))->pluck('key');
    expect($areas)->toContain('programmes', 'cohorts', 'admissions', 'finance', 'certificates', 'hub', 'website', 'inbox', 'classrooms', 'people', 'settings', 'reports');

    $finance = collect($response->json('data.roles'))->firstWhere('name', 'finance-officer');

    expect($finance['levels']['finance']['level'])->toBe('delete')
        ->and($finance['levels']['programmes']['level'])->toBe('none')
        ->and($finance['editable'])->toBeTrue();

    $super = collect($response->json('data.roles'))->firstWhere('name', 'super-admin');
    expect($super['editable'])->toBeFalse();
});

test('setting an area level grants cumulative permissions immediately and audits the change', function (): void {
    $actor = actingAsRole('super-admin');
    $role = Role::query()->where('name', 'support')->firstOrFail();

    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", ['levels' => ['programmes' => 'write']])
        ->assertOk()
        ->assertJsonPath('data.matrix.programmes.level', 'write');

    $role->refresh();
    expect($role->hasPermissionTo('programmes.view-any'))->toBeTrue()
        ->and($role->hasPermissionTo('programmes.update'))->toBeTrue()
        ->and($role->hasPermissionTo('programmes.delete'))->toBeFalse();

    // Effective immediately for a user already holding the role.
    $user = userWithRole('support');
    expect($user->fresh()->can('programmes.update'))->toBeTrue();

    $log = AuditLog::query()->where('action', 'role.matrix_updated')->where('actor_id', $actor->id)->firstOrFail();
    expect($log->metadata['before']['programmes'])->toBe('none')
        ->and($log->metadata['after']['programmes'])->toBe('write');

    // Delete implies write implies read; none removes everything in the area.
    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", ['levels' => ['programmes' => 'delete']])->assertOk();
    expect($role->fresh()->hasPermissionTo('programmes.delete'))->toBeTrue();

    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", ['levels' => ['programmes' => 'none']])->assertOk();
    expect($role->fresh()->hasPermissionTo('programmes.view-any'))->toBeFalse();
});

test('removing write removes delete, and the staff pass follows the matrix', function (): void {
    actingAsRole('super-admin');
    $role = Role::query()->create(['name' => 'tmp-role', 'guard_name' => 'web']);

    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", ['levels' => ['hub' => 'write']])->assertOk();
    expect($role->fresh()->hasPermissionTo('admin.access'))->toBeTrue();

    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", ['levels' => ['hub' => 'read']])->assertOk();
    expect($role->fresh()->hasPermissionTo('hub-spaces.manage'))->toBeFalse()
        ->and($role->fresh()->hasPermissionTo('hub-bookings.view-any'))->toBeTrue();

    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", ['levels' => ['hub' => 'none']])->assertOk();
    expect($role->fresh()->hasPermissionTo('admin.access'))->toBeFalse();
});

test('matrix updates reject unknown areas and levels, and super-admin is not editable', function (): void {
    actingAsRole('super-admin');
    $role = Role::query()->where('name', 'support')->firstOrFail();
    $super = Role::query()->where('name', 'super-admin')->firstOrFail();

    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", ['levels' => ['nonsense' => 'read']])->assertUnprocessable();
    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", ['levels' => ['hub' => 'superpowers']])->assertUnprocessable();
    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", [])->assertUnprocessable();
    $this->putJson("/api/v1/admin/roles/{$super->id}/matrix", ['levels' => ['hub' => 'none']])->assertStatus(409);
});

test('creating a custom role copies admissions-officer by default and audits it', function (): void {
    $actor = actingAsRole('super-admin');

    $this->postJson('/api/v1/admin/roles', ['name' => 'events-coordinator'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'events-coordinator')
        ->assertJsonPath('data.is_system', false);

    $custom = Role::query()->where('name', 'events-coordinator')->firstOrFail();
    $template = Role::query()->where('name', 'admissions-officer')->firstOrFail();

    expect($custom->permissions->pluck('name')->sort()->values()->all())
        ->toBe($template->permissions->pluck('name')->sort()->values()->all())
        ->and(AuditLog::query()->where('action', 'role.created')->where('actor_id', $actor->id)->count())->toBe(1);

    $this->postJson('/api/v1/admin/roles', ['name' => 'events-coordinator'])->assertUnprocessable();
    $this->postJson('/api/v1/admin/roles', ['name' => 'Bad Name'])->assertUnprocessable();
    $this->postJson('/api/v1/admin/roles', ['name' => 'another', 'copy_from' => 'does-not-exist'])->assertUnprocessable();
});

test('role endpoints require the roles permissions (admin lacks them, super-admin passes)', function (): void {
    seedRolesAndPermissions();
    $role = Role::query()->where('name', 'support')->firstOrFail();

    actingAsRole('admin');
    $this->getJson('/api/v1/admin/roles')->assertForbidden();
    $this->postJson('/api/v1/admin/roles', ['name' => 'abc'])->assertForbidden();
    $this->putJson("/api/v1/admin/roles/{$role->id}/matrix", ['levels' => ['hub' => 'none']])->assertForbidden();

    actingAsRole('super-admin');
    $this->getJson('/api/v1/admin/roles')->assertOk();
    $this->getJson("/api/v1/admin/roles/{$role->id}")->assertOk()->assertJsonStructure(['data' => ['id', 'name', 'permissions', 'matrix']]);
});

test('roles list supports search and sort', function (): void {
    actingAsRole('super-admin');

    $this->getJson('/api/v1/admin/roles?q=finance')->assertOk()->assertJsonCount(1, 'data');

    $names = $this->getJson('/api/v1/admin/roles?sort=-name&per_page=50')->assertOk()->json('data.*.name');
    $sorted = $names;
    rsort($sorted);
    expect($names)->toBe($sorted);
});
