<?php

declare(strict_types=1);

use App\Actions\Payments\ReserveSeat;
use App\Enums\ApplicationStatus;
use App\Enums\PaymentEventType;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PromoCode;
use App\Models\PromoRedemption;
use App\Models\Scholarship;
use App\Models\SeatReservation;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Database\Seeders\PromoCodeSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        PromoCodeSeeder::class,
    ]);
});

test('initiates online payment, computes fee and discount server-side, ignores client amount and status, and reserves a seat', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 10, 'seats_reserved' => 0, 'seats_taken' => 0]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);

    $response = $this->postJson("/api/v1/applications/{$application->reference}/payments", [
        'method' => 'online',
        'promo_code' => 'tfn10',
        // Attempted tampering by client:
        'amount' => 100,
        'amount_due_kobo' => 0,
        'fee_kobo' => 100,
        'discount_kobo' => 15_000_000,
        'status' => 'paid',
        'paid_at' => '2026-01-01T00:00:00Z',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.application_reference', $application->reference)
        ->assertJsonPath('data.method', 'online')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.fee_kobo', 15_000_000)
        ->assertJsonPath('data.discount_kobo', 1_500_000)
        ->assertJsonPath('data.amount_due_kobo', 13_500_000)
        ->assertJsonPath('data.gateway', 'fake')
        ->assertJsonPath('data.paid_at', null);

    expect($response->json('data.authorization_url'))->toStartWith('https://')
        ->and($response->json('data'))->not->toHaveKey('gateway_payload');

    $payment = Payment::query()->where('reference', $response->json('data.reference'))->firstOrFail();

    expect($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->amount_due_kobo)->toBe(13_500_000)
        ->and($payment->paid_at)->toBeNull()
        ->and($cohort->fresh()?->seats_reserved)->toBe(1)
        ->and($application->fresh()?->status)->toBe(ApplicationStatus::AwaitingPayment)
        ->and(PromoRedemption::query()->where('payment_id', $payment->id)->count())->toBe(1)
        ->and(PromoCode::query()->byCode('TFN10')->first()?->redemptions_count)->toBe(1)
        ->and(PaymentEvent::query()->where('payment_id', $payment->id)->pluck('event')->all())
        ->toBe([PaymentEventType::Initiated, PaymentEventType::GatewayInitialized]);
});

test('initiates bank transfer with bank details from settings, unique narration, and 30-minute window', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));

    Setting::query()->where('key', 'bank_name')->update(['value' => 'Providus Bank']);
    Setting::query()->where('key', 'bank_account_number')->update(['value' => '1234567890']);

    $cohort = Cohort::factory()->create(['seats_total' => 5, 'seats_reserved' => 0, 'seats_taken' => 0]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);

    $response = $this->postJson("/api/v1/applications/{$application->reference}/payments", [
        'method' => 'transfer',
    ])->assertCreated();

    $response->assertJsonPath('data.method', 'transfer')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.bank.bank_name', 'Providus Bank')
        ->assertJsonPath('data.bank.account_name', 'TurboFlux Network Solutions Ltd')
        ->assertJsonPath('data.bank.account_number', '1234567890')
        ->assertJsonPath('data.amount_due_kobo', 15_000_000)
        ->assertJsonPath('data.expires_at', '2026-11-20T10:30:00+00:00')
        ->assertJsonPath('data.seconds_remaining', 1800);

    expect((string) $response->json('data.narration'))->toMatch('/^TFN-\d{5}$/');
});

test('partial scholarship application pays balance via same flow and 100 percent scholarship is rejected', function (): void {
    $cohort = Cohort::factory()->create(['fee_kobo' => 15_000_000, 'seats_total' => 5]);

    $women = Scholarship::factory()->create(['code' => 'women', 'percent' => 60]);
    $partialApp = Application::factory()->scholarship($women)->create([
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::Awarded,
    ]);

    $this->postJson("/api/v1/applications/{$partialApp->reference}/payments", [
        'method' => 'online',
    ])
        ->assertCreated()
        ->assertJsonPath('data.fee_kobo', 6_000_000)
        ->assertJsonPath('data.amount_due_kobo', 6_000_000);

    $merit = Scholarship::factory()->create(['code' => 'merit', 'percent' => 100]);
    $fullApp = Application::factory()->scholarship($merit)->create([
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::Awarded,
    ]);

    $this->postJson("/api/v1/applications/{$fullApp->reference}/payments", [
        'method' => 'online',
    ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'CONFLICT');
});

test('returns 409 when cohort is full and concurrent reservations do not oversell', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 1, 'seats_reserved' => 0, 'seats_taken' => 0]);
    $app1 = Application::factory()->create(['cohort_id' => $cohort->id]);
    $app2 = Application::factory()->create(['cohort_id' => $cohort->id]);

    // Simulate sequential lock contention: app1 reserves the only seat, app2 fails with 409
    DB::transaction(function () use ($app1, $app2, $cohort): void {
        $this->postJson("/api/v1/applications/{$app1->reference}/payments", ['method' => 'transfer'])
            ->assertCreated();

        $this->postJson("/api/v1/applications/{$app2->reference}/payments", ['method' => 'transfer'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'CONFLICT');

        $freshCohort = $cohort->fresh();
        expect($freshCohort?->seats_reserved)->toBe(1)
            ->and($freshCohort?->seats_available)->toBe(0);
    });

    // Direct ReserveSeat under lock also refuses oversell
    $app3 = Application::factory()->create(['cohort_id' => $cohort->id]);
    expect(fn () => app(ReserveSeat::class)->handle($cohort, $app3))
        ->toThrow(ConflictHttpException::class);
});

test('idempotency-key replay returns identical response without reserving a second seat', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5, 'seats_reserved' => 0, 'seats_taken' => 0]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);

    $key = 'pay-init-idem-001';

    $first = $this->postJson("/api/v1/applications/{$application->reference}/payments", [
        'method' => 'transfer',
    ], ['Idempotency-Key' => $key])->assertCreated();

    $second = $this->postJson("/api/v1/applications/{$application->reference}/payments", [
        'method' => 'transfer',
    ], ['Idempotency-Key' => $key])->assertCreated();

    expect($second->json('data.reference'))->toBe($first->json('data.reference'))
        ->and($second->json('data.narration'))->toBe($first->json('data.narration'))
        ->and(Payment::query()->count())->toBe(1)
        ->and($cohort->fresh()?->seats_reserved)->toBe(1);

    // Mismatched payload with same Idempotency-Key -> 409
    $this->postJson("/api/v1/applications/{$application->reference}/payments", [
        'method' => 'online',
    ], ['Idempotency-Key' => $key])
        ->assertStatus(409)
        ->assertJsonPath('code', 'CONFLICT');
});

test('payment status lookup is second-factor protected like applications', function (): void {
    $plainToken = 'status-secret-token-1234567890';
    $application = Application::factory()->create([
        'email' => 'payer@example.com',
        'status_token_hash' => Application::hashStatusToken($plainToken),
    ]);
    $payment = Payment::factory()->transfer()->create([
        'application_id' => $application->id,
    ]);

    // Missing email/token -> 422
    $this->getJson("/api/v1/payments/{$payment->reference}")
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');

    // Wrong email -> 404
    $this->getJson("/api/v1/payments/{$payment->reference}?email=attacker@example.com")
        ->assertStatus(404);

    // Wrong token -> 404
    $this->getJson("/api/v1/payments/{$payment->reference}?token=wrong-token-value-123456")
        ->assertStatus(404);

    // Valid email -> 200
    $this->getJson("/api/v1/payments/{$payment->reference}?email=PAYER@EXAMPLE.COM")
        ->assertOk()
        ->assertJsonPath('data.reference', $payment->reference)
        ->assertJsonPath('data.status', 'pending');

    // Valid token -> 200
    $this->getJson("/api/v1/payments/{$payment->reference}?token={$plainToken}")
        ->assertOk()
        ->assertJsonPath('data.reference', $payment->reference);
});

test('transfer-made moves payment to awaiting_verification only and never marks paid', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);

    $init = $this->postJson("/api/v1/applications/{$application->reference}/payments", [
        'method' => 'transfer',
    ])->assertCreated();

    $paymentRef = (string) $init->json('data.reference');

    $res = $this->postJson("/api/v1/payments/{$paymentRef}/transfer-made")
        ->assertOk()
        ->assertJsonPath('data.status', 'awaiting_verification')
        ->assertJsonPath('data.paid_at', null);

    $payment = Payment::query()->where('reference', $paymentRef)->firstOrFail();

    expect($payment->status)->toBe(PaymentStatus::AwaitingVerification)
        ->and($payment->paid_at)->toBeNull()
        ->and($application->fresh()?->status)->toBe(ApplicationStatus::AwaitingPayment)
        ->and($cohort->fresh()?->seats_reserved)->toBe(1)
        ->and($cohort->fresh()?->seats_taken)->toBe(0)
        ->and(PaymentEvent::query()->where('payment_id', $payment->id)->latest('created_at')->first()?->event)
        ->toBe(PaymentEventType::TransferMarkedMade);
});

test('bank transfer window expires via scheduled command, releases held seats, and renew creates a new narration', function (): void {
    $start = CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC');
    $this->travelTo($start);

    $cohort = Cohort::factory()->create(['seats_total' => 3, 'seats_reserved' => 0, 'seats_taken' => 0]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);

    $init = $this->postJson("/api/v1/applications/{$application->reference}/payments", [
        'method' => 'transfer',
    ])->assertCreated();

    $paymentRef = (string) $init->json('data.reference');
    $oldNarration = (string) $init->json('data.narration');

    expect($cohort->fresh()?->seats_reserved)->toBe(1);

    // Cannot renew before expiry
    $this->postJson("/api/v1/payments/{$paymentRef}/renew")
        ->assertStatus(409);

    // Travel past 30-minute window and run scheduled command
    $this->travelTo($start->addMinutes(31));

    $this->artisan('payments:expire-windows')->assertSuccessful();

    $payment = Payment::query()->where('reference', $paymentRef)->firstOrFail();
    $reservation = SeatReservation::query()->where('payment_id', $payment->id)->firstOrFail();

    expect($payment->status)->toBe(PaymentStatus::Expired)
        ->and($reservation->status)->toBe(SeatReservationStatus::Released)
        ->and($cohort->fresh()?->seats_reserved)->toBe(0)
        ->and($cohort->fresh()?->seats_available)->toBe(3)
        ->and(PaymentEvent::query()->where('payment_id', $payment->id)->pluck('event')->all())
        ->toContain(PaymentEventType::Expired);

    // Renew creates a new window with a new narration and re-reserves seat
    $renew = $this->postJson("/api/v1/payments/{$paymentRef}/renew")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.expires_at', '2026-11-20T11:01:00+00:00')
        ->assertJsonPath('data.seconds_remaining', 1800);

    $newNarration = (string) $renew->json('data.narration');
    expect($newNarration)->not->toBe($oldNarration)
        ->and($newNarration)->toMatch('/^TFN-\d{5}$/')
        ->and($cohort->fresh()?->seats_reserved)->toBe(1)
        ->and(PaymentEvent::query()->where('payment_id', $payment->id)->pluck('event')->all())
        ->toContain(PaymentEventType::Renewed);

    // Verify scheduler registers payments:expire-windows every minute
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event): bool => str_contains((string) $event->command, 'payments:expire-windows'));
    expect($events)->toHaveCount(1)
        ->and($events->first()?->expression)->toBe('* * * * *');
});
