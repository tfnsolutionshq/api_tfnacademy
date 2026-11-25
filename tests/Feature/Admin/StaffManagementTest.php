<?php

declare(strict_types=1);

use App\Actions\Admin\Staff\DeleteStaff;
use App\Actions\Admin\Staff\SetStaffActive;
use App\Actions\Admin\Staff\SyncStaffRoles;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

test('creating staff sets must_change_password, assigns roles, emails an invitation and audits it', function (): void {
    Notification::fake();
    $actor = actingAsRole('super-admin');

    $response = $this->postJson('/api/v1/admin/staff', [
        'name' => 'Ada Obi',
        'email' => 'Ada.Obi@example.com',
        'phone' => '08031234567',
        'roles' => ['finance-officer'],
    ])->assertCreated()
        ->assertJsonPath('data.email', 'ada.obi@example.com')
        ->assertJsonPath('data.roles', ['finance-officer'])
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonMissingPath('data.password');

    $staff = User::query()->findOrFail($response->json('data.id'));

    expect($staff->hasRole('finance-officer'))->toBeTrue()
        ->and($staff->is_active)->toBeTrue()
        ->and(auditCount('staff.created', $actor->id))->toBe(1);

    Notification::assertSentTo($staff, StaffInvitationNotification::class);
});

test('creating staff validates input, rejects duplicates and the student role', function (): void {
    actingAsRole('super-admin');
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/v1/admin/staff', [
        'name' => 'Someone',
        'email' => 'taken@example.com',
        'roles' => ['student'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'roles.0']);

    $this->postJson('/api/v1/admin/staff', ['name' => 'X', 'email' => 'x@example.com', 'roles' => ['no-such-role']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['roles.0']);
});

test('only users with users.create can create staff, and only super-admins can grant super-admin', function (): void {
    seedRolesAndPermissions();
    actingAsRole('support');
    $this->postJson('/api/v1/admin/staff', ['name' => 'A B', 'email' => 'a@example.com', 'roles' => ['support']])->assertForbidden();

    // `admin` holds users.create but is not a super-admin.
    actingAsRole('admin');
    $this->postJson('/api/v1/admin/staff', ['name' => 'A B', 'email' => 'b@example.com', 'roles' => ['super-admin']])->assertForbidden();
    expect(User::query()->where('email', 'b@example.com')->exists())->toBeFalse();

    $this->postJson('/api/v1/admin/staff', ['name' => 'A B', 'email' => 'c@example.com', 'roles' => ['support']])->assertCreated();
});

test('staff list excludes students and supports search, filters and sort', function (): void {
    actingAsRole('super-admin');
    userWithRole('student', ['name' => 'Only A Student']);
    userWithRole('finance-officer', ['name' => 'Zed Finance']);
    userWithRole('support', ['name' => 'Amy Support', 'is_active' => false]);

    $this->getJson('/api/v1/admin/staff?per_page=50')->assertOk()
        ->assertJsonMissing(['name' => 'Only A Student'])
        ->assertJsonFragment(['name' => 'Zed Finance']);

    $this->getJson('/api/v1/admin/staff?q=amy')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/staff?filter[role]=finance-officer')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/staff?filter[is_active]=false')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Amy Support');

    $names = $this->getJson('/api/v1/admin/staff?sort=-name')->assertOk()->json('data.*.name');
    $sorted = $names;
    rsort($sorted);
    expect($names)->toBe($sorted);
});

test('a student cannot be fetched or modified through the staff endpoints', function (): void {
    actingAsRole('super-admin');
    $student = userWithRole('student');

    $this->getJson("/api/v1/admin/staff/{$student->id}")->assertNotFound();
    $this->patchJson("/api/v1/admin/staff/{$student->id}", ['name' => 'Hacked'])->assertNotFound();
});

test('updating staff changes the profile and writes an audit row', function (): void {
    $actor = actingAsRole('super-admin');
    $staff = userWithRole('support', ['name' => 'Old Name']);

    $this->patchJson("/api/v1/admin/staff/{$staff->id}", ['name' => 'New Name', 'phone' => '08031112222'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name');

    expect($staff->fresh()->name)->toBe('New Name')
        ->and(auditCount('staff.updated', $actor->id))->toBe(1);

    $this->patchJson("/api/v1/admin/staff/{$staff->id}", ['email' => 'not-an-email'])->assertUnprocessable();
});

test('deactivating staff revokes their tokens immediately and activating restores access', function (): void {
    $actor = actingAsRole('super-admin');
    $staff = userWithRole('finance-officer');
    $token = tokenFor($staff);

    $this->withToken($token)->getJson('/api/v1/admin/ping')->assertOk();

    $this->postJson("/api/v1/admin/staff/{$staff->id}/deactivate")
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($staff->tokens()->count())->toBe(0)
        ->and(auditCount('staff.deactivated', $actor->id))->toBe(1);

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/admin/ping')->assertUnauthorized();

    // Back to the acting admin (withToken persists headers on the test instance).
    $this->flushHeaders();
    Sanctum::actingAs($actor, ['*']);

    $this->postJson("/api/v1/admin/staff/{$staff->id}/activate")->assertOk()->assertJsonPath('data.is_active', true);
    expect(auditCount('staff.activated', $actor->id))->toBe(1);
});

test('staff roles can be replaced and the change is audited with before and after', function (): void {
    $actor = actingAsRole('super-admin');
    $staff = userWithRole('support');

    $this->putJson("/api/v1/admin/staff/{$staff->id}/roles", ['roles' => ['hub-manager', 'finance-officer']])
        ->assertOk()
        ->assertJsonPath('data.roles', ['finance-officer', 'hub-manager']);

    $log = AuditLog::query()->where('action', 'staff.roles_changed')->where('actor_id', $actor->id)->firstOrFail();

    expect($log->metadata['before'])->toBe(['support'])
        ->and($log->metadata['after'])->toBe(['finance-officer', 'hub-manager']);

    $this->putJson("/api/v1/admin/staff/{$staff->id}/roles", ['roles' => []])->assertUnprocessable();
});

test('deleting staff soft-deletes the account and writes an audit row', function (): void {
    $actor = actingAsRole('super-admin');
    $staff = userWithRole('support');

    $this->deleteJson("/api/v1/admin/staff/{$staff->id}")->assertNoContent();

    expect(User::query()->whereKey($staff->id)->exists())->toBeFalse()
        ->and(User::withTrashed()->whereKey($staff->id)->exists())->toBeTrue()
        ->and(auditCount('staff.deleted', $actor->id))->toBe(1);
});

test('an admin cannot modify, deactivate, delete or re-role a super-admin account', function (): void {
    actingAsRole('admin');
    $superAdmin = userWithRole('super-admin');

    $this->patchJson("/api/v1/admin/staff/{$superAdmin->id}", ['name' => 'Nope'])->assertForbidden();
    $this->postJson("/api/v1/admin/staff/{$superAdmin->id}/deactivate")->assertForbidden();
    $this->putJson("/api/v1/admin/staff/{$superAdmin->id}/roles", ['roles' => ['support']])->assertForbidden();
    $this->deleteJson("/api/v1/admin/staff/{$superAdmin->id}")->assertForbidden();
});

test('the last active super-admin cannot be deactivated, deleted or demoted (409)', function (): void {
    $onlySuperAdmin = userWithRole('super-admin');
    // A second, non-super user performs the actions via a role that may touch super-admins is impossible, so the
    // last-admin rule is exercised by a super-admin acting on another super-admin who is the only *active* one.
    $actor = userWithRole('super-admin', ['is_active' => false]);
    Sanctum::actingAs($actor, ['*']);

    // Inactive actor cannot reach the API at all; use a service-level assertion instead of HTTP for that edge:
    expect(fn () => app(SetStaffActive::class)->handle($actor, $onlySuperAdmin, false))
        ->toThrow(ConflictHttpException::class);

    expect(fn () => app(DeleteStaff::class)->handle($actor, $onlySuperAdmin))
        ->toThrow(ConflictHttpException::class);

    expect(fn () => app(SyncStaffRoles::class)->handle($actor, $onlySuperAdmin, ['support']))
        ->toThrow(ConflictHttpException::class);

    expect($onlySuperAdmin->fresh()->is_active)->toBeTrue()
        ->and($onlySuperAdmin->fresh()->hasRole('super-admin'))->toBeTrue();
});

test('with two active super-admins one can be deactivated; then the remaining one is protected over HTTP', function (): void {
    $first = actingAsRole('super-admin');
    $second = userWithRole('super-admin');

    $this->postJson("/api/v1/admin/staff/{$second->id}/deactivate")->assertOk();

    // Now $first is the last active super-admin: self-deactivation, self-demotion and self-deletion are all refused.
    $this->postJson("/api/v1/admin/staff/{$first->id}/deactivate")->assertStatus(409)->assertJsonPath('code', 'CONFLICT');
    $this->deleteJson("/api/v1/admin/staff/{$first->id}")->assertStatus(409);
    $this->putJson("/api/v1/admin/staff/{$first->id}/roles", ['roles' => ['admin']])->assertStatus(409);

    expect($first->fresh()->is_active)->toBeTrue()
        ->and($first->fresh()->hasRole('super-admin'))->toBeTrue();
});

test('a super-admin can still be demoted when another active super-admin exists', function (): void {
    actingAsRole('super-admin');
    $other = userWithRole('super-admin');

    $this->putJson("/api/v1/admin/staff/{$other->id}/roles", ['roles' => ['admin']])->assertOk();

    expect($other->fresh()->hasRole('super-admin'))->toBeFalse();
});
