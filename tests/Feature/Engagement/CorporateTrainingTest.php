<?php

declare(strict_types=1);

use App\Enums\CorporateDeliveryPreference;
use App\Enums\CorporateRequestStatus;
use App\Models\CorporateRequest;
use App\Models\CorporateTrainingArea;
use App\Notifications\CorporateRequestConfirmationNotification;
use App\Notifications\InternalCorporateRequestAlertNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\KidsAndCorporateSeeder;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(KidsAndCorporateSeeder::class);
});

function validCorporatePayload(array $overrides = []): array
{
    return array_merge([
        'organisation' => 'Anambra Microfinance Bank',
        'industry' => 'Banking and Finance',
        'team_size' => '25-40',
        'training_areas' => ['Cybersecurity Awareness', 'ai-and-productivity'],
        'delivery_preference' => 'either',
        'contact_name' => 'Ikechukwu Eze',
        'email' => 'Ikechukwu.Eze@Example.com',
        'phone' => '+234 809 555 1234',
        'message' => 'We would like a tailored four-week cybersecurity and AI productivity bootcamp for staff.',
    ], $overrides);
}

test('GET /api/v1/corporate returns seeded corporate content and excludes inactive areas', function (): void {
    $this->seed(KidsAndCorporateSeeder::class);

    CorporateTrainingArea::factory()->inactive()->create([
        'slug' => 'archived-area',
        'name' => 'Archived Area',
    ]);

    $response = $this->getJson('/api/v1/corporate');

    $response->assertOk()
        ->assertJsonCount(8, 'data.training_areas')
        ->assertJsonCount(3, 'data.formats')
        ->assertJsonCount(3, 'data.customisation')
        ->assertJsonCount(6, 'data.who_we_train')
        ->assertJsonCount(4, 'data.process_steps')
        ->assertJsonPath('data.delivery_options', ['on_site', 'online', 'either'])
        ->assertJsonPath('data.training_areas.0.name', 'Digital Skills Training')
        ->assertJsonPath('data.process_steps.0.step', 1);

    expect(Str::isUuid((string) $response->json('data.training_areas.0.id')))->toBeTrue();
});

test('submits corporate training request with real fields, consent IP, and queues notifications', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC'));
    Notification::fake();

    $response = $this->postJson('/api/v1/corporate/requests', validCorporatePayload([
        'consent' => true,
    ]), [
        'REMOTE_ADDR' => '197.210.55.12',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'new')
        ->assertJsonPath('data.organisation', 'Anambra Microfinance Bank')
        ->assertJsonPath('data.training_areas', ['Cybersecurity Awareness', 'AI and Productivity'])
        ->assertJsonPath('data.delivery_preference', 'either');

    $reference = (string) $response->json('data.reference');
    expect($reference)->toMatch('/^CRP-\d{5}$/')
        ->and($response->json('data'))->not->toHaveKeys(['consent_ip', 'notes', 'assigned_to']);

    $corporateRequest = CorporateRequest::query()->where('reference', $reference)->firstOrFail();

    expect($corporateRequest->status)->toBe(CorporateRequestStatus::New)
        ->and($corporateRequest->delivery_preference)->toBe(CorporateDeliveryPreference::Either)
        ->and($corporateRequest->email)->toBe('ikechukwu.eze@example.com')
        ->and($corporateRequest->consent_at?->toIso8601String())->toBe('2026-11-20T12:00:00+00:00')
        ->and($corporateRequest->consent_ip)->toBe('197.210.55.12');

    Notification::assertSentTo($corporateRequest, CorporateRequestConfirmationNotification::class);
    Notification::assertSentOnDemand(
        InternalCorporateRequestAlertNotification::class,
        fn (InternalCorporateRequestAlertNotification $n, array $channels, object $notifiable): bool => ($notifiable->routes['mail'] ?? null) === config('tfn.mailboxes.corporate'),
    );
});

test('corporate notifications are queued', function (): void {
    Queue::fake();

    $this->postJson('/api/v1/corporate/requests', validCorporatePayload())->assertCreated();

    Queue::assertPushed(SendQueuedNotifications::class, 2);
});

test('enforces all corporate request validation rules', function (
    array $overrides,
    string $field,
): void {
    $this->postJson('/api/v1/corporate/requests', validCorporatePayload($overrides))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'missing organisation' => [['organisation' => ''], 'organisation'],
    'missing industry' => [['industry' => ''], 'industry'],
    'missing team_size' => [['team_size' => ''], 'team_size'],
    'empty training_areas' => [['training_areas' => []], 'training_areas'],
    'unknown training area' => [['training_areas' => ['Underwater Basket Weaving']], 'training_areas.0'],
    'invalid delivery_preference' => [['delivery_preference' => 'hybrid'], 'delivery_preference'],
    'missing contact_name' => [['contact_name' => ''], 'contact_name'],
    'invalid email' => [['email' => 'bad'], 'email'],
    'invalid phone' => [['phone' => '123'], 'phone'],
    'under minimum message' => [['message' => 'Too short'], 'message'],
]);

test('corporate request rejects honeypot and enforces 5/min rate limit', function (): void {
    Notification::fake();

    $this->postJson('/api/v1/corporate/requests', validCorporatePayload([
        'website' => 'https://spam.example.com',
    ]))
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['website']]);

    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.40.3.1'])
            ->postJson('/api/v1/corporate/requests', validCorporatePayload([
                'email' => "corp{$i}@example.com",
            ]))
            ->assertCreated();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.40.3.1'])
        ->postJson('/api/v1/corporate/requests', validCorporatePayload([
            'email' => 'corp6@example.com',
        ]))
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
