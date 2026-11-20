<?php

declare(strict_types=1);

use App\Enums\ConsultationStatus;
use App\Models\ConsultationRequest;
use App\Models\Programme;
use App\Notifications\ConsultationConfirmationNotification;
use App\Notifications\InternalConsultationAlertNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupOptionSeeder;
use Database\Seeders\ProgrammeSeeder;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed([
        LookupOptionSeeder::class,
        ProgrammeSeeder::class,
    ]);
});

function validConsultationPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ngozi Nwosu',
        'company' => 'Awka Commerce Ltd',
        'email' => 'Ngozi.Nwosu@Example.com',
        'phone' => '+234 803 777 8888',
        'need' => 'Frontend Development',
        'engagement_type' => 'Full-time hire',
        'budget_range' => 'NGN 300,000 to 700,000',
        'message' => 'We need a React and TypeScript developer to join our product team in Q1.',
    ], $overrides);
}

test('submits hire-talent consultation with nullable talent UUID, consent IP, and queues notifications', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 13:00:00', 'UTC'));
    Notification::fake();

    $talentUuid = Str::uuid()->toString();

    $response = $this->postJson('/api/v1/consultations', validConsultationPayload([
        'talent_id' => $talentUuid,
        'talent_code' => 't1',
        'consent' => true,
    ]), [
        'REMOTE_ADDR' => '102.89.10.77',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'new')
        ->assertJsonPath('data.need', 'Frontend Development')
        ->assertJsonPath('data.engagement_type', 'Full-time hire')
        ->assertJsonPath('data.budget_range', 'NGN 300,000 to 700,000');

    $reference = (string) $response->json('data.reference');
    expect($reference)->toMatch('/^CON-\d{5}$/')
        ->and($response->json('data'))->not->toHaveKeys(['consent_ip', 'notes', 'assigned_to']);

    $consultation = ConsultationRequest::query()->where('reference', $reference)->firstOrFail();

    expect($consultation->status)->toBe(ConsultationStatus::New)
        ->and($consultation->talent_id)->toBe($talentUuid)
        ->and($consultation->talent_code)->toBe('t1')
        ->and($consultation->email)->toBe('ngozi.nwosu@example.com')
        ->and($consultation->consent_at?->toIso8601String())->toBe('2026-11-20T13:00:00+00:00')
        ->and($consultation->consent_ip)->toBe('102.89.10.77');

    Notification::assertSentTo($consultation, ConsultationConfirmationNotification::class);
    Notification::assertSentOnDemand(
        InternalConsultationAlertNotification::class,
        fn (InternalConsultationAlertNotification $n, array $channels, object $notifiable): bool => ($notifiable->routes['mail'] ?? null) === config('tfn.mailboxes.consultations'),
    );
});

test('consultation accepts "Not sure yet" need and queues notifications', function (): void {
    Queue::fake();

    $this->postJson('/api/v1/consultations', validConsultationPayload([
        'need' => 'Not sure yet',
    ]))
        ->assertCreated()
        ->assertJsonPath('data.need', 'Not sure yet');

    Queue::assertPushed(SendQueuedNotifications::class, 2);
});

test('enforces all consultation validation rules', function (
    array $overrides,
    string $field,
): void {
    $this->postJson('/api/v1/consultations', validConsultationPayload($overrides))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'missing company' => [['company' => ''], 'company'],
    'invalid email' => [['email' => 'bad-email'], 'email'],
    'invalid phone' => [['phone' => '1234'], 'phone'],
    'unknown need' => [['need' => 'Quantum Computing'], 'need'],
    'invalid engagement_type' => [['engagement_type' => 'Internship'], 'engagement_type'],
    'invalid budget_range' => [['budget_range' => 'Free'], 'budget_range'],
    'under minimum message' => [['message' => 'Short'], 'message'],
    'invalid talent_id uuid' => [['talent_id' => 'not-a-uuid'], 'talent_id'],
]);

test('consultation rejects unpublished programme as need', function (): void {
    $programme = Programme::query()->where('slug', 'frontend')->firstOrFail();
    $programme->update(['is_published' => false]);

    $this->postJson('/api/v1/consultations', validConsultationPayload([
        'need' => 'Frontend Development',
    ]))
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['need']]);
});

test('consultation rejects honeypot and enforces 5/min rate limit', function (): void {
    Notification::fake();

    $this->postJson('/api/v1/consultations', validConsultationPayload([
        'website' => 'spam',
    ]))
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['website']]);

    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.40.4.1'])
            ->postJson('/api/v1/consultations', validConsultationPayload([
                'email' => "client{$i}@example.com",
            ]))
            ->assertCreated();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.40.4.1'])
        ->postJson('/api/v1/consultations', validConsultationPayload([
            'email' => 'client6@example.com',
        ]))
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
