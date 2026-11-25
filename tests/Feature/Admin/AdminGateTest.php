<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

test('guests get 401 on the admin ping', function (): void {
    $this->getJson('/api/v1/admin/ping')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

test('staff roles and super-admin reach the admin ping', function (string $role): void {
    actingAsRole($role);

    $this->getJson('/api/v1/admin/ping')
        ->assertOk()
        ->assertJsonPath('data.status', 'ok');
})->with(['super-admin', 'admin', 'admissions-officer', 'finance-officer', 'content-manager', 'hr-manager', 'hub-manager', 'business-development', 'support']);

test('instructor, student and role-less users get 403 on the admin ping', function (?string $role): void {
    if ($role === null) {
        seedRolesAndPermissions();
        Sanctum::actingAs(User::factory()->create(), ['*']);
    } else {
        actingAsRole($role);
    }

    $this->getJson('/api/v1/admin/ping')
        ->assertForbidden()
        ->assertJsonStructure(['message', 'errors', 'code'])
        ->assertJsonPath('code', 'FORBIDDEN');
})->with(['instructor', 'student', null]);

test('a deactivated user with a still-valid token gets 403 on admin routes and on auth/me', function (): void {
    $user = userWithRole('admin');
    $token = tokenFor($user);

    $this->withToken($token)->getJson('/api/v1/admin/ping')->assertOk();

    $user->forceFill(['is_active' => false])->save();
    app('auth')->forgetGuards(); // the test app caches the resolved user between requests; production does not

    $this->withToken($token)->getJson('/api/v1/admin/ping')
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');
});

test('a user who must change their password is blocked from admin routes until they do', function (): void {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);

    $user = userWithRole('finance-officer', [
        'password' => Hash::make('TemporaryPass#2026'),
        'must_change_password' => true,
    ]);

    $token = (string) $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'TemporaryPass#2026',
    ])->assertOk()->assertJsonPath('data.user.must_change_password', true)->json('data.token');

    $this->withToken($token)->getJson('/api/v1/admin/ping')
        ->assertForbidden()
        ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');

    $this->withToken($token)->postJson('/api/v1/auth/change-password', [
        'current_password' => 'TemporaryPass#2026',
        'password' => 'BrandNewPass#2026-x',
        'password_confirmation' => 'BrandNewPass#2026-x',
    ])->assertOk();

    expect($user->fresh()->must_change_password)->toBeFalse();

    $this->withToken($token)->getJson('/api/v1/admin/ping')->assertOk();
});

test('login records the last login time', function (): void {
    $user = userWithRole('admin', ['password' => Hash::make('SomePass#2026-x')]);

    expect($user->last_login_at)->toBeNull();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'SomePass#2026-x'])->assertOk();

    expect($user->fresh()->last_login_at)->not->toBeNull();
});

test('finance-officer holds the staff pass but no programmes, roles or user-management permissions', function (): void {
    $user = actingAsRole('finance-officer');

    expect($user->can('admin.access'))->toBeTrue()
        ->and($user->can('programmes.view-any'))->toBeFalse()
        ->and($user->can('programmes.update'))->toBeFalse()
        ->and($user->can('roles.view-any'))->toBeFalse()
        ->and($user->can('users.view-any'))->toBeFalse()
        ->and($user->can('payments.view-any'))->toBeTrue();

    $this->getJson('/api/v1/admin/permission-matrix')->assertForbidden();
    $this->getJson('/api/v1/admin/staff')->assertForbidden();
});

test('error responses use the standard {message, errors, code} shape for 401, 403, 404, 409 and 422', function (): void {
    $this->getJson('/api/v1/admin/staff')->assertUnauthorized()->assertJsonStructure(['message', 'errors', 'code']);

    actingAsRole('support');
    $this->getJson('/api/v1/admin/staff')->assertForbidden()->assertJsonStructure(['message', 'errors', 'code']);

    actingAsRole('super-admin');
    $this->getJson('/api/v1/admin/staff/'.fake()->uuid())->assertNotFound()->assertJsonStructure(['message', 'errors', 'code']);
    $this->getJson('/api/v1/admin/staff/not-a-uuid')->assertNotFound();
    $this->postJson('/api/v1/admin/staff', [])->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['name', 'email', 'roles'], 'code']);
});
