<?php

declare(strict_types=1);

use App\Enums\KidsRegistrationStatus;
use App\Models\KidsProgramme;
use App\Models\KidsRegistration;
use App\Notifications\InternalKidsRegistrationAlertNotification;
use App\Notifications\KidsRegistrationConfirmationNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\KidsAndCorporateSeeder;
use Database\Seeders\LookupOptionSeeder;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed([
        LookupOptionSeeder::class,
        KidsAndCorporateSeeder::class,
    ]);
});

function validKidsPayload(array $overrides = []): array
{
    return array_merge([
        'parent_name' => 'Chinedu Okafor',
        'child_first_name' => 'Kamsi',
        'email' => 'Chinedu.Okafor@Example.com',
        'phone' => '0803 123-4567',
        'age_group' => 'Kids (7 to 12)',
        'programme' => 'Young Coders',
        'consent' => true,
    ], $overrides);
}

test('kids seeder is idempotent and GET /api/v1/kids returns age groups and active programmes', function (): void {
    $this->seed(KidsAndCorporateSeeder::class);

    KidsProgramme::factory()->inactive()->create([
        'slug' => 'hidden-kids-track',
        'name' => 'Hidden Kids Track',
        'sort_order' => 0,
    ]);

    expect(KidsProgramme::query()->count())->toBe(7);

    $response = $this->getJson('/api/v1/kids');

    $response->assertOk()
        ->assertJsonPath('data.age_groups', ['Kids (7 to 12)', 'Teens (13 to 17)'])
        ->assertJsonCount(6, 'data.programmes')
        ->assertJsonPath('data.programmes.0.name', 'Young Coders');

    expect(Str::isUuid((string) $response->json('data.programmes.0.id')))->toBeTrue();
});

test('submits kids registration, persists consent with IP, normalises phone, and queues notifications', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));
    Notification::fake();

    $response = $this->postJson('/api/v1/kids/registrations', validKidsPayload([
        'programme' => 'young-coders',
    ]), [
        'REMOTE_ADDR' => '102.89.10.50',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'new')
        ->assertJsonPath('data.age_group', 'Kids (7 to 12)')
        ->assertJsonPath('data.programme.slug', 'young-coders')
        ->assertJsonPath('data.consent_version', 'v1');

    $reference = (string) $response->json('data.reference');
    expect($reference)->toMatch('/^KID-\d{5}$/')
        ->and($response->json('data'))->not->toHaveKeys(['consent_ip', 'notes', 'assigned_to']);

    $registration = KidsRegistration::query()->where('reference', $reference)->firstOrFail();

    expect($registration->status)->toBe(KidsRegistrationStatus::New)
        ->and($registration->email)->toBe('chinedu.okafor@example.com')
        ->and($registration->phone)->toBe('+2348031234567')
        ->and($registration->consent_at->toIso8601String())->toBe('2026-11-20T10:00:00+00:00')
        ->and($registration->consent_version)->toBe('v1')
        ->and($registration->consent_ip)->toBe('102.89.10.50');

    Notification::assertSentTo($registration, KidsRegistrationConfirmationNotification::class);
    Notification::assertSentOnDemand(
        InternalKidsRegistrationAlertNotification::class,
        fn (InternalKidsRegistrationAlertNotification $n, array $channels, object $notifiable): bool => ($notifiable->routes['mail'] ?? null) === config('tfn.mailboxes.admissions'),
    );
});

test('kids notifications are pushed onto the queue', function (): void {
    Queue::fake();

    $this->postJson('/api/v1/kids/registrations', validKidsPayload())
        ->assertCreated();

    Queue::assertPushed(SendQueuedNotifications::class, 2);
});

test('enforces all kids registration validation rules including invalid age group and programme', function (
    array $overrides,
    string $field,
): void {
    $this->postJson('/api/v1/kids/registrations', validKidsPayload($overrides))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'missing parent_name' => [['parent_name' => ''], 'parent_name'],
    'single word parent_name' => [['parent_name' => 'Chinedu'], 'parent_name'],
    'missing child_first_name' => [['child_first_name' => ''], 'child_first_name'],
    'short child_first_name' => [['child_first_name' => 'A'], 'child_first_name'],
    'invalid email' => [['email' => 'bad-email'], 'email'],
    'invalid nigerian phone' => [['phone' => '+14155551234'], 'phone'],
    'invalid age group' => [['age_group' => 'Adults (18+)'], 'age_group'],
    'invalid programme' => [['programme' => 'Nonexistent Track'], 'programme'],
    'consent false' => [['consent' => false], 'consent'],
]);

test('rejects inactive kids programme on registration', function (): void {
    $inactive = KidsProgramme::factory()->inactive()->create([
        'slug' => 'paused-track',
        'name' => 'Paused Track',
    ]);

    $this->postJson('/api/v1/kids/registrations', validKidsPayload([
        'programme' => $inactive->slug,
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errors.programme.0', 'Selected Kids & Teens programme is not available.');
});

test('kids registration rejects honeypot and enforces 5/min rate limit', function (): void {
    Notification::fake();

    $this->postJson('/api/v1/kids/registrations', validKidsPayload([
        'website' => 'https://spam.example.com',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => ['website']]);

    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.40.1.1'])
            ->postJson('/api/v1/kids/registrations', validKidsPayload([
                'email' => "parent{$i}@example.com",
            ]))
            ->assertCreated();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.40.1.1'])
        ->postJson('/api/v1/kids/registrations', validKidsPayload([
            'email' => 'parent6@example.com',
        ]))
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
