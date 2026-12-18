<?php

declare(strict_types=1);

use App\Models\TalentProfile;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

/*
|--------------------------------------------------------------------------
| Existing signed-in endpoints must answer byte for byte as before the student build
|--------------------------------------------------------------------------
| The files in tests/Fixtures/snapshots were recorded before any student code was written.
| Re-record only for an approved change: SNAPSHOT_WRITE=1 php artisan test --filter=ExistingResponses
*/

const SNAPSHOT_USER = '01900000-0000-7000-8000-000000000001';
const SNAPSHOT_NOTIFICATION = '01900000-0000-7000-8000-000000000002';
const SNAPSHOT_PASSWORD = 'Old-Password-123';

beforeEach(function (): void {
    config(['app.url' => 'http://localhost']);
    URL::forceRootUrl('http://localhost');
    Notification::fake();
    $this->travelTo('2026-01-15 09:00:00');
});

function snapshotUser(): User
{
    return User::factory()->create([
        'id' => SNAPSHOT_USER,
        'name' => 'Ada Obi',
        'email' => 'ada.obi@gmail.com',
        'password' => Hash::make(SNAPSHOT_PASSWORD),
    ]);
}

function assertSameBytes(string $name, TestResponse $response): void
{
    $body = $response->getStatusCode()."\n".preg_replace('/"token":"[^"]+"/', '"token":"<token>"', (string) $response->getContent());
    $path = base_path("tests/Fixtures/snapshots/{$name}.txt");

    if (getenv('SNAPSHOT_WRITE') === '1') {
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $body);
    }

    expect($body)->toBe(str_replace("\r\n", "\n", (string) file_get_contents($path)));
}

test('login, me and logout answer as before', function (): void {
    snapshotUser();

    $login = $this->postJson('/api/v1/auth/login', ['email' => 'ada.obi@gmail.com', 'password' => SNAPSHOT_PASSWORD]);
    assertSameBytes('auth-login', $login);

    $headers = ['Authorization' => 'Bearer '.$login->json('data.token')];
    assertSameBytes('auth-me', $this->getJson('/api/v1/auth/me', $headers));
    assertSameBytes('auth-logout', $this->postJson('/api/v1/auth/logout', [], $headers));
});

test('login failures answer as before', function (): void {
    snapshotUser();

    assertSameBytes('auth-login-wrong', $this->postJson('/api/v1/auth/login', ['email' => 'ada.obi@gmail.com', 'password' => 'nope']));
    assertSameBytes('auth-login-empty', $this->postJson('/api/v1/auth/login', []));
    assertSameBytes('auth-me-guest', $this->getJson('/api/v1/auth/me'));
});

test('password change answers as before', function (): void {
    $headers = ['Authorization' => 'Bearer '.tokenFor(snapshotUser())];

    assertSameBytes('auth-change-password-invalid', $this->postJson('/api/v1/auth/change-password', [], $headers));
    assertSameBytes('auth-change-password', $this->postJson('/api/v1/auth/change-password', [
        'current_password' => SNAPSHOT_PASSWORD,
        'password' => 'Brand-New-Passphrase-9182!',
        'password_confirmation' => 'Brand-New-Passphrase-9182!',
    ], $headers));
});

test('forgot password answers as before', function (): void {
    assertSameBytes('auth-forgot-password', $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@gmail.com']));
});

test('talent consent answers as before', function (): void {
    $user = snapshotUser();
    TalentProfile::factory()->create([
        'user_id' => $user->id,
        'code' => 'TAL-00001',
        'name' => 'Ada Obi',
        'role_title' => 'Data Analyst',
        'consent_given_at' => null,
        'is_published' => false,
    ]);
    $headers = ['Authorization' => 'Bearer '.tokenFor($user)];

    assertSameBytes('me-consent-show', $this->getJson('/api/v1/me/talent-consent', $headers));
    assertSameBytes('me-consent-give', $this->putJson('/api/v1/me/talent-consent', ['consent' => true], $headers));
    assertSameBytes('me-consent-withdraw', $this->putJson('/api/v1/me/talent-consent', ['consent' => false], $headers));
});

test('the in-app notification endpoints answer as before', function (): void {
    $user = snapshotUser();
    $user->notifications()->create([
        'id' => SNAPSHOT_NOTIFICATION,
        'type' => 'template.welcome',
        'data' => ['title' => 'Welcome', 'body' => 'Hello'],
    ]);
    $headers = ['Authorization' => 'Bearer '.tokenFor($user)];

    assertSameBytes('me-notifications', $this->getJson('/api/v1/me/notifications', $headers));
    assertSameBytes('me-notification-read', $this->postJson('/api/v1/me/notifications/'.SNAPSHOT_NOTIFICATION.'/read', [], $headers));
    assertSameBytes('me-notifications-read-all', $this->postJson('/api/v1/me/notifications/read-all', [], $headers));
});
