<?php

declare(strict_types=1);

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Notifications\HubBookingConfirmationNotification;
use App\Notifications\InternalHubBookingAlertNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\HubSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        HubSeeder::class,
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-01-10 10:00:00', 'Africa/Lagos'));
});

function validHubQuotePayload(array $overrides = []): array
{
    return array_merge([
        'space' => 'training',
        'plan' => 'hourly',
        'units' => 2,
        'guests' => 15,
        'start_date' => '2026-01-20',
        'start_time' => '10:00',
    ], $overrides);
}

function validHubBookingPayload(array $overrides = []): array
{
    return array_merge(validHubQuotePayload(), [
        'name' => 'Ifeoma Okafor',
        'email' => 'Ifeoma.Okafor@Example.com',
        'phone' => '+234 803 555 0199',
        'notes' => 'Need projector and whiteboard ready.',
        'consent' => true,
    ], $overrides);
}

test('quote endpoint computes totals without persisting and matches created booking totals for all spaces', function (
    string $space,
    string $plan,
    int $units,
    int $guests,
    string $startDate,
    string $startTime,
    string $expectedEndDate,
    string $expectedEndTime,
    int $expectedSeats,
    int $expectedTotalKobo,
): void {
    Notification::fake();

    $payload = validHubQuotePayload([
        'space' => $space,
        'plan' => $plan,
        'units' => $units,
        'guests' => $guests,
        'start_date' => $startDate,
        'start_time' => $startTime,
    ]);

    $quoteResponse = $this->postJson('/api/v1/hub/quote', $payload);

    $quoteResponse->assertOk()
        ->assertJsonPath('data.end_date', $expectedEndDate)
        ->assertJsonPath('data.end_time', $expectedEndTime)
        ->assertJsonPath('data.seats', $expectedSeats)
        ->assertJsonPath('data.total_kobo', $expectedTotalKobo)
        ->assertJsonPath('data.is_available', true);

    expect(HubBooking::query()->count())->toBe(0);

    $bookingResponse = $this->postJson('/api/v1/hub/bookings', validHubBookingPayload($payload));

    $bookingResponse->assertCreated()
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.end_date', $quoteResponse->json('data.end_date'))
        ->assertJsonPath('data.end_time', $quoteResponse->json('data.end_time'))
        ->assertJsonPath('data.seats', $quoteResponse->json('data.seats'))
        ->assertJsonPath('data.total_kobo', $quoteResponse->json('data.total_kobo'));
})->with([
    'training hourly' => ['training', 'hourly', 1, 20, '2026-01-20', '17:00', '2026-01-20', '18:00', 1, 1_000_000],
    'flexi daily per seat' => ['flexi', 'daily', 3, 4, '2026-01-20', '09:00', '2026-01-22', '18:00', 4, 4_200_000],
    'meeting monthly 31 Jan clamping' => ['meeting', 'monthly', 1, 8, '2026-01-31', '09:30', '2026-02-27', '18:00', 1, 35_000_000],
    'meeting annual' => ['meeting', 'annual', 2, 6, '2026-01-15', '08:00', '2028-01-14', '18:00', 1, 760_000_000],
]);

test('booking ignores client-supplied total/status, generates HUB-xxxxx reference, and queues notifications', function (): void {
    Notification::fake();

    $response = $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => 'flexi',
        'plan' => 'daily',
        'units' => 2,
        'guests' => 3,
        'start_date' => '2026-01-25',
        'start_time' => '09:00',
        'total_kobo' => 100,
        'seats' => 1,
        'status' => 'confirmed',
        'confirmed_at' => '2026-01-10T10:00:00Z',
    ]), [
        'REMOTE_ADDR' => '102.89.10.22',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.seats', 3)
        ->assertJsonPath('data.total_kobo', 2_100_000)
        ->assertJsonPath('data.total', 'NGN 21,000');

    $reference = (string) $response->json('data.reference');
    expect($reference)->toMatch('/^HUB-\d{5}$/')
        ->and($response->json('data'))->not->toHaveKeys(['consent_ip', 'confirmed_by']);

    $booking = HubBooking::query()->where('reference', $reference)->firstOrFail();

    expect($booking->status)->toBe(HubBookingStatus::Requested)
        ->and($booking->confirmed_at)->toBeNull()
        ->and($booking->email)->toBe('ifeoma.okafor@example.com')
        ->and($booking->consent_ip)->toBe('102.89.10.22');

    Notification::assertSentTo($booking, HubBookingConfirmationNotification::class);
    Notification::assertSentOnDemand(
        InternalHubBookingAlertNotification::class,
        fn (InternalHubBookingAlertNotification $n, array $channels, object $notifiable): bool => ($notifiable->routes['mail'] ?? null) === config('tfn.mailboxes.hub'),
    );
});

test('quote and booking endpoints reject invalid inputs with 422', function (
    array $overrides,
    string $field,
): void {
    $this->postJson('/api/v1/hub/quote', validHubQuotePayload($overrides))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => [$field]]);

    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload($overrides))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'hourly cutoff 17:30 + 1h' => [['start_time' => '17:30', 'units' => 1], 'start_time'],
    'flexi hourly rejected' => [['space' => 'flexi', 'plan' => 'hourly'], 'plan'],
    'guests over capacity' => [['space' => 'meeting', 'guests' => 11], 'guests'],
    'units over max' => [['plan' => 'hourly', 'units' => 11, 'start_time' => '08:00'], 'units'],
    'past date rejected' => [['start_date' => '2026-01-09'], 'start_date'],
    'unknown space rejected' => [['space' => 'nonexistent'], 'space'],
]);

test('booking rejects missing or invalid contact details', function (array $overrides, string $field): void {
    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload($overrides))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'invalid email' => [['email' => 'not-an-email'], 'email'],
    'invalid phone' => [['phone' => '123'], 'phone'],
]);

test('exclusive spaces return 409 on overlapping bookings and allow booking after cancellation or at adjacent time', function (string $spaceSlug): void {
    Notification::fake();

    $first = $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => $spaceSlug,
        'plan' => 'hourly',
        'units' => 2,
        'guests' => 2,
        'start_date' => '2026-02-10',
        'start_time' => '10:00',
    ]));
    $first->assertCreated();

    // Overlapping hourly booking -> 409 Conflict
    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => $spaceSlug,
        'plan' => 'hourly',
        'units' => 1,
        'guests' => 1,
        'start_date' => '2026-02-10',
        'start_time' => '11:00',
    ]))
        ->assertStatus(409)
        ->assertJsonPath('code', 'CONFLICT');

    // Quote reflects unavailability without saving
    $this->postJson('/api/v1/hub/quote', validHubQuotePayload([
        'space' => $spaceSlug,
        'plan' => 'hourly',
        'units' => 1,
        'guests' => 1,
        'start_date' => '2026-02-10',
        'start_time' => '11:00',
    ]))
        ->assertOk()
        ->assertJsonPath('data.is_available', false);

    // Adjacent non-overlapping booking starting at 12:00 -> 201 Created
    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => $spaceSlug,
        'plan' => 'hourly',
        'units' => 2,
        'guests' => 2,
        'start_date' => '2026-02-10',
        'start_time' => '12:00',
    ]))->assertCreated();

    // Cancelling the first booking frees the 10:00-12:00 slot
    $booking = HubBooking::query()->where('reference', $first->json('data.reference'))->firstOrFail();
    $booking->update([
        'status' => HubBookingStatus::Cancelled,
        'cancelled_at' => now(),
    ]);

    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => $spaceSlug,
        'plan' => 'hourly',
        'units' => 1,
        'guests' => 1,
        'start_date' => '2026-02-10',
        'start_time' => '11:00',
    ]))->assertCreated();
})->with(['meeting', 'training']);

test('flexi desk enforces cumulative seat capacity across overlapping bookings and frees seats when cancelled', function (): void {
    Notification::fake();

    $first = $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => 'flexi',
        'plan' => 'daily',
        'units' => 2,
        'guests' => 8,
        'start_date' => '2026-02-15',
        'start_time' => '09:00',
    ]));
    $first->assertCreated()->assertJsonPath('data.seats', 8);

    // 8 + 4 = 12 <= 12 -> ok
    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => 'flexi',
        'plan' => 'daily',
        'units' => 1,
        'guests' => 4,
        'start_date' => '2026-02-16',
        'start_time' => '09:00',
    ]))->assertCreated();

    // 8 + 4 + 1 = 13 > 12 on 2026-02-16 -> 409 Conflict
    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => 'flexi',
        'plan' => 'daily',
        'units' => 1,
        'guests' => 1,
        'start_date' => '2026-02-16',
        'start_time' => '09:00',
    ]))
        ->assertStatus(409)
        ->assertJsonPath('code', 'CONFLICT');

    // Separate non-overlapping day (2026-02-15 still has 4 seats left because second booking is only on 2026-02-16)
    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => 'flexi',
        'plan' => 'daily',
        'units' => 1,
        'guests' => 4,
        'start_date' => '2026-02-15',
        'start_time' => '09:00',
    ]))->assertCreated();

    // Cancel first booking -> frees 8 seats on 2026-02-16
    $booking = HubBooking::query()->where('reference', $first->json('data.reference'))->firstOrFail();
    $booking->update([
        'status' => HubBookingStatus::Cancelled,
        'cancelled_at' => now(),
    ]);

    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'space' => 'flexi',
        'plan' => 'daily',
        'units' => 1,
        'guests' => 6,
        'start_date' => '2026-02-16',
        'start_time' => '09:00',
    ]))->assertCreated();
});

test('hub bookings endpoint rejects honeypot and enforces 5/min rate limit', function (): void {
    Notification::fake();

    $this->postJson('/api/v1/hub/bookings', validHubBookingPayload([
        'website' => 'https://spam.example.com',
    ]))
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['website']]);

    $space = HubSpace::query()->where('slug', 'flexi')->firstOrFail();
    expect($space->capacity)->toBe(12);

    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.60.6.1'])
            ->postJson('/api/v1/hub/bookings', validHubBookingPayload([
                'space' => 'flexi',
                'plan' => 'daily',
                'units' => 1,
                'guests' => 1,
                'start_date' => '2026-03-01',
                'start_time' => '09:00',
                'email' => "guest{$i}@example.com",
            ]))
            ->assertCreated();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.60.6.1'])
        ->postJson('/api/v1/hub/bookings', validHubBookingPayload([
            'space' => 'flexi',
            'plan' => 'daily',
            'units' => 1,
            'guests' => 1,
            'start_date' => '2026-03-01',
            'start_time' => '09:00',
            'email' => 'guest6@example.com',
        ]))
        ->assertStatus(429)
        ->assertJsonPath('code', 'RATE_LIMITED');
});
