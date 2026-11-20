<?php

declare(strict_types=1);

use App\Enums\ContactMessageStatus;
use App\Models\ContactMessage;
use App\Notifications\ContactMessageConfirmationNotification;
use App\Notifications\InternalContactMessageAlertNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupOptionSeeder;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->seed(LookupOptionSeeder::class);
});

function validContactPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Amaka Obi',
        'email' => 'Amaka.Obi@Example.com',
        'topic' => 'Choosing a programme',
        'message' => 'Hello team, could you help me compare Frontend Development and Full-Stack Web Development?',
    ], $overrides);
}

test('submits contact message, records optional consent with IP, and sends queued notifications', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 11:00:00', 'UTC'));
    Notification::fake();

    $response = $this->postJson('/api/v1/contact', validContactPayload([
        'phone' => '+234 803 111 2222',
        'consent' => true,
    ]), [
        'REMOTE_ADDR' => '105.112.10.1',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'new')
        ->assertJsonPath('data.topic', 'Choosing a programme');

    $reference = (string) $response->json('data.reference');
    expect($reference)->toMatch('/^MSG-\d{5}$/')
        ->and($response->json('data'))->not->toHaveKeys(['consent_ip', 'notes', 'assigned_to', 'reply_note']);

    $message = ContactMessage::query()->where('reference', $reference)->firstOrFail();

    expect($message->status)->toBe(ContactMessageStatus::New)
        ->and($message->email)->toBe('amaka.obi@example.com')
        ->and($message->phone)->toBe('+234 803 111 2222')
        ->and($message->consent_at?->toIso8601String())->toBe('2026-11-20T11:00:00+00:00')
        ->and($message->consent_version)->toBe('v1')
        ->and($message->consent_ip)->toBe('105.112.10.1');

    Notification::assertSentTo($message, ContactMessageConfirmationNotification::class);
    Notification::assertSentOnDemand(
        InternalContactMessageAlertNotification::class,
        fn (InternalContactMessageAlertNotification $n, array $channels, object $notifiable): bool => ($notifiable->routes['mail'] ?? null) === config('tfn.mailboxes.contact'),
    );
});

test('contact notifications are queued', function (): void {
    Queue::fake();

    $this->postJson('/api/v1/contact', validContactPayload())->assertCreated();

    Queue::assertPushed(SendQueuedNotifications::class, 2);
});

test('enforces all contact validation rules including minimum message length and topic', function (
    array $overrides,
    string $field,
): void {
    $this->postJson('/api/v1/contact', validContactPayload($overrides))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'short name' => [['name' => 'A'], 'name'],
    'invalid email' => [['email' => 'not-an-email'], 'email'],
    'invalid phone' => [['phone' => '12345'], 'phone'],
    'missing topic' => [['topic' => ''], 'topic'],
    'invalid topic' => [['topic' => 'Random topic'], 'topic'],
    'missing message' => [['message' => ''], 'message'],
    'under minimum message length' => [['message' => 'Too short'], 'message'],
]);

test('contact rejects honeypot and enforces 5/min rate limit', function (): void {
    Notification::fake();

    $this->postJson('/api/v1/contact', validContactPayload([
        'website' => 'spam-bot',
    ]))
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['website']]);

    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.40.2.1'])
            ->postJson('/api/v1/contact', validContactPayload([
                'email' => "sender{$i}@example.com",
            ]))
            ->assertCreated();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.40.2.1'])
        ->postJson('/api/v1/contact', validContactPayload([
            'email' => 'sender6@example.com',
        ]))
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
