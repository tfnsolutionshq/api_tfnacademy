<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

test('staff user can login, inspect profile, and logout with uuid sanctum token', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $now = CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC');
    $this->travelTo($now);

    $user = User::factory()->create([
        'email' => 'admissions@tfnacademy.com',
        'password' => Hash::make('SecurePass#2026'),
    ]);
    $user->assignRole('admissions-officer');

    $loginResponse = $this->postJson('/api/v1/auth/login', [
        'email' => 'Admissions@TFNAcademy.com',
        'password' => 'SecurePass#2026',
        'device_name' => 'admin-web',
    ]);

    $loginResponse->assertOk()
        ->assertJsonStructure([
            'data' => [
                'token',
                'token_type',
                'expires_at',
                'user' => ['id', 'name', 'email', 'is_active', 'roles', 'permissions'],
            ],
        ])
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.expires_at', $now->addMinutes(480)->toIso8601String())
        ->assertJsonPath('data.user.email', 'admissions@tfnacademy.com')
        ->assertJsonMissingPath('data.user.password')
        ->assertJsonMissingPath('data.user.deleted_at');

    $token = (string) $loginResponse->json('data.token');
    $storedToken = PersonalAccessToken::query()->first();

    expect($storedToken)->not->toBeNull()
        ->and(Str::isUuid((string) $storedToken?->id))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'auth.login')->where('actor_id', $user->id)->exists())->toBeTrue();

    $meResponse = $this->withToken($token)->getJson('/api/v1/auth/me');

    $meResponse->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.roles.0', 'admissions-officer');

    $logoutResponse = $this->withToken($token)->postJson('/api/v1/auth/logout');
    $logoutResponse->assertNoContent();

    expect(PersonalAccessToken::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'auth.logout')->where('actor_id', $user->id)->exists())->toBeTrue();
});

test('token expires after configured 8 hours', function (): void {
    $now = CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC');
    $this->travelTo($now);

    $user = User::factory()->create([
        'password' => Hash::make('SecurePass#2026'),
    ]);

    $token = (string) $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'SecurePass#2026',
    ])->json('data.token');

    $this->travelTo($now->addMinutes(481));

    $this->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

test('logout-all revokes every active token for the user', function (): void {
    $user = User::factory()->create([
        'password' => Hash::make('SecurePass#2026'),
    ]);

    $tokenOne = (string) $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'SecurePass#2026',
        'device_name' => 'laptop',
    ])->json('data.token');

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'SecurePass#2026',
        'device_name' => 'phone',
    ])->assertOk();

    expect($user->tokens()->count())->toBe(2);

    $this->withToken($tokenOne)
        ->postJson('/api/v1/auth/logout-all')
        ->assertNoContent();

    expect($user->tokens()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'auth.logout_all')->where('actor_id', $user->id)->exists())->toBeTrue();
});

test('deactivated user cannot login and invalid credentials fail validation', function (): void {
    $inactive = User::factory()->inactive()->create([
        'password' => Hash::make('SecurePass#2026'),
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => $inactive->email,
        'password' => 'wrong-password',
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_FAILED');

    $this->postJson('/api/v1/auth/login', [
        'email' => $inactive->email,
        'password' => 'SecurePass#2026',
    ])->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

test('login endpoint is throttled after 5 attempts per minute per email and ip', function (): void {
    $user = User::factory()->create([
        'password' => Hash::make('SecurePass#2026'),
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});

test('unauthenticated requests to protected auth routes return 401 envelope', function (): void {
    $this->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJson([
            'message' => 'Unauthenticated.',
            'code' => 'UNAUTHENTICATED',
        ]);
});

test('password reset enforces minimum length and uncompromised check and revokes tokens', function (): void {
    Notification::fake();
    Http::fake([
        'api.pwnedpasswords.com/*' => Http::response('', 200),
    ]);

    $user = User::factory()->create([
        'password' => Hash::make('OldSecurePass#2026'),
    ]);
    $user->createToken('existing-session');

    $this->postJson('/api/v1/auth/forgot-password', [
        'email' => $user->email,
    ])->assertOk();

    Notification::assertSentTo($user, ResetPassword::class);

    $token = Password::broker()->createToken($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_FAILED');

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'TfnAcademy!2026Strong',
        'password_confirmation' => 'TfnAcademy!2026Strong',
    ])->assertOk();

    expect(Hash::check('TfnAcademy!2026Strong', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'auth.password_reset')->where('actor_id', $user->id)->exists())->toBeTrue();
});

test('authenticated user can change password and other tokens are revoked', function (): void {
    Http::fake([
        'api.pwnedpasswords.com/*' => Http::response('', 200),
    ]);

    $user = User::factory()->create([
        'password' => Hash::make('OldSecurePass#2026'),
    ]);

    $currentToken = (string) $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'OldSecurePass#2026',
        'device_name' => 'current-device',
    ])->json('data.token');

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'OldSecurePass#2026',
        'device_name' => 'other-device',
    ])->assertOk();

    expect($user->tokens()->count())->toBe(2);

    $this->withToken($currentToken)
        ->postJson('/api/v1/auth/change-password', [
            'current_password' => 'WrongPassword#2026',
            'password' => 'NewSecurePass#2026!',
            'password_confirmation' => 'NewSecurePass#2026!',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_FAILED');

    $this->withToken($currentToken)
        ->postJson('/api/v1/auth/change-password', [
            'current_password' => 'OldSecurePass#2026',
            'password' => 'NewSecurePass#2026!',
            'password_confirmation' => 'NewSecurePass#2026!',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Your password has been updated.');

    expect(Hash::check('NewSecurePass#2026!', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'auth.password_changed')->where('actor_id', $user->id)->exists())->toBeTrue();
});
