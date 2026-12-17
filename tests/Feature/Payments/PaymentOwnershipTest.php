<?php

declare(strict_types=1);

use App\Models\Application;
use App\Models\Cohort;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->seed(SettingSeeder::class);
    Notification::fake();
});

const OWNER_TOKEN = 'owner-status-token-1234567890';

function ownedApplication(): Application
{
    return Application::factory()->create([
        'cohort_id' => Cohort::factory()->create(['seats_total' => 10])->id,
        'status_token_hash' => Application::hashStatusToken(OWNER_TOKEN),
    ]);
}

/**
 * A transfer payment started by its owner, as its reference.
 */
function ownedTransfer(Application $application): string
{
    return (string) test()->postJson("/api/v1/applications/{$application->reference}/payments", [
        'method' => 'transfer',
        'email' => $application->email,
    ])->assertCreated()->json('data.reference');
}

test('with the requirement off, calls without proof still work and are logged', function (): void {
    Log::spy();
    $application = ownedApplication();

    $reference = $this->postJson("/api/v1/applications/{$application->reference}/payments", ['method' => 'transfer'])
        ->assertCreated()
        ->json('data.reference');
    $this->postJson("/api/v1/payments/{$reference}/transfer-made")->assertOk();

    Log::shouldHaveReceived('warning')->twice();
});

test('with the requirement on, all three calls need an email or token', function (): void {
    $application = ownedApplication();
    $reference = ownedTransfer($application);
    config(['tfn.require_payment_proof' => true]);

    foreach ([
        "/api/v1/applications/{$application->reference}/payments",
        "/api/v1/payments/{$reference}/transfer-made",
        "/api/v1/payments/{$reference}/renew",
    ] as $url) {
        $this->postJson($url, ['method' => 'transfer'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Provide the applicant email address or verification token.');
    }

    $this->assertDatabaseHas('payments', ['reference' => $reference, 'status' => 'pending']);
});

test('with the requirement on, a wrong email or token is not found', function (array $proof): void {
    $application = ownedApplication();
    $reference = ownedTransfer($application);
    config(['tfn.require_payment_proof' => true]);

    $this->postJson("/api/v1/payments/{$reference}/transfer-made", $proof)->assertNotFound();

    $this->assertDatabaseHas('payments', ['reference' => $reference, 'status' => 'pending']);
})->with([
    'email' => [['email' => 'someone.else@gmail.com']],
    'token' => [['token' => 'not-the-owners-token-000000']],
]);

test('with the requirement on, the owner can pay with either proof, in the body or a header', function (string $kind, bool $header): void {
    config(['tfn.require_payment_proof' => true]);
    $application = ownedApplication();
    $value = $kind === 'email' ? $application->email : OWNER_TOKEN;
    $headers = $header ? [$kind === 'email' ? 'X-Applicant-Email' : 'X-Application-Token' => $value] : [];
    $proof = $header ? [] : [$kind => $value];

    $reference = $this->postJson("/api/v1/applications/{$application->reference}/payments", ['method' => 'transfer', ...$proof], $headers)
        ->assertCreated()
        ->json('data.reference');
    $this->postJson("/api/v1/payments/{$reference}/transfer-made", $proof, $headers)->assertOk();
})->with(['email', 'token'])->with(['body' => false, 'header' => true]);

test('with the requirement on, a repeated idempotency key is not replayed to someone else', function (): void {
    config(['tfn.require_payment_proof' => true]);
    $application = ownedApplication();
    $url = "/api/v1/applications/{$application->reference}/payments";
    $headers = ['Idempotency-Key' => 'replay-1'];
    $owner = ['method' => 'transfer', 'email' => $application->email];

    $first = $this->postJson($url, $owner, $headers)->assertCreated()->json('data.reference');

    $this->postJson($url, ['method' => 'transfer', 'email' => 'someone.else@gmail.com'], $headers)->assertNotFound();
    $this->postJson($url, $owner, $headers)->assertCreated()->assertJsonPath('data.reference', $first);
});

test('one address cannot get past the payment limit by changing the reference', function (): void {
    foreach (range(1, 20) as $n) {
        $this->postJson("/api/v1/payments/PAY-{$n}/transfer-made")->assertNotFound();
    }

    $this->postJson('/api/v1/payments/PAY-21/transfer-made')->assertTooManyRequests();
});

test('one address is also limited by the hour', function (): void {
    $this->freezeTime();

    foreach (range(1, 100) as $n) {
        $this->postJson("/api/v1/payments/PAY-{$n}/renew")->assertNotFound();

        if ($n % 20 === 0) {
            $this->travel(61)->seconds();
        }
    }

    $this->postJson('/api/v1/payments/PAY-101/renew')->assertTooManyRequests();
});
