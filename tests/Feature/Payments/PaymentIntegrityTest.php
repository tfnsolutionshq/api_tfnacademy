<?php

declare(strict_types=1);

use App\Actions\Admin\Admissions\RecordCashPayment;
use App\Actions\Payments\MarkPaymentPaid;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PromoCode;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;
use App\Models\SeatReservation;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

beforeEach(function (): void {
    $this->seed(SettingSeeder::class);
    Notification::fake();
    Storage::fake('local');
});

function checkout(Application $application, string $method = 'online', ?string $code = null): Payment
{
    $response = test()->postJson("/api/v1/applications/{$application->reference}/payments", array_filter([
        'method' => $method,
        'promo_code' => $code,
    ]))->assertCreated();

    return Payment::query()->where('reference', $response->json('data.reference'))->firstOrFail();
}

function deliverWebhook(Payment $payment, string $event, string $eventId, ?int $amount = null): void
{
    $raw = (string) json_encode([
        'event' => $event,
        'data' => [
            'id' => $eventId,
            'reference' => $payment->gateway_reference ?? $payment->reference,
            'amount' => $amount ?? $payment->amount_due_kobo,
            'currency' => $payment->currency,
            'metadata' => ['payment_reference' => $payment->reference],
        ],
    ], JSON_THROW_ON_ERROR);

    test()->call('POST', '/api/v1/webhooks/paystack', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $raw, (string) config('tfn.paystack.webhook_secret')),
    ], $raw)->assertOk();
}

/** A 60% scholarship application in the state an award leaves it in. */
function awardedScholarshipApplication(Cohort $cohort, int $percent = 60): Application
{
    $application = Application::factory()
        ->scholarship(Scholarship::factory()->create(['percent' => $percent]))
        ->create([
            'programme_id' => $cohort->programme_id,
            'cohort_id' => $cohort->id,
            'status' => ApplicationStatus::AwaitingPayment,
            'email' => 'winner@example.com',
        ]);

    ScholarshipApplicationDetail::factory()->create(['application_id' => $application->id, 'awarded_percent' => $percent]);

    PromoCode::factory()->create([
        'code' => 'SCH-WOMEN-9TQX',
        'kind' => 'scholarship',
        'bound_email' => 'winner@example.com',
        'application_id' => $application->id,
        'value' => $percent,
        'max_redemptions' => 1,
    ]);

    return $application;
}

// ── paid but not recorded ───────────────────────────────────────────────────

test('a successful charge for a cohort that filled up is recorded and joins the allocation queue', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 1]);
    $application = Application::factory()->create(['programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id]);
    $payment = checkout($application);

    deliverWebhook($payment, 'charge.failed', 'evt_1');
    $cohort->refresh()->update(['seats_taken' => 1]);

    app(MarkPaymentPaid::class)->handle($payment->fresh());

    expect($payment->fresh()?->status)->toBe(PaymentStatus::Paid)
        ->and($application->fresh()?->status)->toBe(ApplicationStatus::Paid)
        ->and($application->fresh()?->cohort_id)->toBeNull()
        ->and($cohort->fresh()?->seats_taken)->toBe(1)
        ->and(Enrolment::query()->where('application_id', $application->id)->first()?->status)->toBe(EnrolmentStatus::Paid);
});

test('a successful charge for a withdrawn application is recorded and flagged for review', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $payment = checkout($application);
    $application->fresh()?->update(['status' => ApplicationStatus::Withdrawn]);

    app(MarkPaymentPaid::class)->handle($payment->fresh());

    $paidEvent = PaymentEvent::query()->where('payment_id', $payment->id)->where('event', 'paid')->firstOrFail();

    expect($payment->fresh()?->status)->toBe(PaymentStatus::Paid)
        ->and($application->fresh()?->status)->toBe(ApplicationStatus::Withdrawn)
        ->and($cohort->fresh()?->seats_taken)->toBe(0)
        ->and($paidEvent->metadata['needs_review'] ?? null)->toBe('application_closed');
});

// ── webhook ─────────────────────────────────────────────────────────────────

test('a success after a failure with the same gateway event id is not treated as a replay', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $payment = checkout($application);

    deliverWebhook($payment, 'charge.failed', 'trx_55');
    deliverWebhook($payment, 'charge.success', 'trx_55');

    expect($payment->fresh()?->status)->toBe(PaymentStatus::Paid)
        ->and($cohort->fresh()?->seats_taken)->toBe(1);
});

test('an underpaid charge is stored as a failed attempt and does not confirm the payment', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $payment = checkout($application);

    deliverWebhook($payment, 'charge.success', 'trx_low', 100);
    deliverWebhook($payment, 'charge.success', 'trx_low', 100);

    $rejected = PaymentEvent::query()->where('payment_id', $payment->id)->where('event', 'webhook_received')->get();

    expect($payment->fresh()?->status)->toBe(PaymentStatus::Pending)
        ->and($rejected)->toHaveCount(1)
        ->and($rejected->first()?->metadata['needs_review'] ?? null)->toBe('amount_mismatch');
});

// ── code limits ─────────────────────────────────────────────────────────────

test('an abandoned or failed checkout gives its code use back, and a late success takes it again', function (): void {
    $code = PromoCode::factory()->create(['code' => 'ONCE', 'max_redemptions' => 1]);
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);

    $payment = checkout($application, 'online', 'ONCE');
    expect($code->fresh()?->redemptions_count)->toBe(1);

    deliverWebhook($payment, 'charge.failed', 'evt_f');
    expect($code->fresh()?->redemptions_count)->toBe(0);

    deliverWebhook($payment, 'charge.success', 'evt_s');
    expect($code->fresh()?->redemptions_count)->toBe(1);
});

test('an applicant can restart checkout with a single-use code they already hold', function (): void {
    $code = PromoCode::factory()->create(['code' => 'ONCE', 'max_redemptions' => 1]);
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);

    checkout($application, 'online', 'ONCE');
    $second = checkout($application, 'online', 'ONCE');

    expect($second->discount_kobo)->toBe(1_500_000)
        ->and($code->fresh()?->redemptions_count)->toBe(1);
});

test('a used-up code is rejected for another applicant', function (): void {
    PromoCode::factory()->create(['code' => 'ONCE', 'max_redemptions' => 1]);
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    checkout(Application::factory()->create(['cohort_id' => $cohort->id]), 'online', 'ONCE');
    $other = Application::factory()->create(['cohort_id' => $cohort->id]);

    $this->postJson("/api/v1/applications/{$other->reference}/payments", ['method' => 'online', 'promo_code' => 'ONCE'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['promo_code']);
});

test('renewing an expired transfer is refused when its code has since been used up', function (): void {
    PromoCode::factory()->create(['code' => 'ONCE', 'max_redemptions' => 1]);
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $first = checkout($application, 'transfer', 'ONCE');

    $this->travel(31)->minutes();
    $this->artisan('payments:expire-windows')->assertSuccessful();
    checkout(Application::factory()->create(['cohort_id' => $cohort->id]), 'online', 'ONCE');

    $this->postJson("/api/v1/payments/{$first->reference}/renew", ['email' => $application->email])
        ->assertUnprocessable();

    expect($first->fresh()?->status)->toBe(PaymentStatus::Expired)
        ->and($cohort->fresh()?->seats_reserved)->toBe(1);
});

// ── online hold expiry ──────────────────────────────────────────────────────

test('an abandoned online checkout releases its seat after the payment window', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $payment = checkout($application);

    $this->travel(31)->minutes();
    $this->artisan('enrolments:expire-holds')->assertSuccessful();

    expect($payment->fresh()?->status)->toBe(PaymentStatus::Expired)
        ->and($cohort->fresh()?->seats_reserved)->toBe(0);
});

// ── scholarship codes and snapshots ─────────────────────────────────────────

test('the owner of a scholarship code pays the balance once and the order records both lines', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = awardedScholarshipApplication($cohort);

    $payment = checkout($application, 'online', 'SCH-WOMEN-9TQX');

    expect($payment->base_fee_kobo)->toBe(15_000_000)
        ->and($payment->amount_due_kobo)->toBe(6_000_000)
        ->and($payment->discount_kobo)->toBe(0)
        ->and($payment->discount_lines)->toEqual([[
            'type' => 'scholarship',
            'label' => $application->scholarship->name,
            'code' => 'SCH-WOMEN-9TQX',
            'percent' => 60,
            'amount_kobo' => 9_000_000,
        ]]);

    deliverWebhook($payment, 'charge.success', 'evt_sch');

    expect(PromoCode::query()->byCode('SCH-WOMEN-9TQX')->first()?->redemptions_count)->toBe(1);
});

test('someone else cannot use a scholarship code', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    awardedScholarshipApplication($cohort);
    $other = Application::factory()->create(['cohort_id' => $cohort->id]);

    $this->postJson("/api/v1/applications/{$other->reference}/payments", ['method' => 'online', 'promo_code' => 'SCH-WOMEN-9TQX'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['promo_code']);

    $this->postJson('/api/v1/promo-codes/validate', ['code' => 'SCH-WOMEN-9TQX', 'application_reference' => $other->reference])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);
});

test('disabling a scholarship code removes the discount', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = awardedScholarshipApplication($cohort);
    PromoCode::query()->byCode('SCH-WOMEN-9TQX')->firstOrFail()->update(['is_active' => false]);

    expect(checkout($application)->amount_due_kobo)->toBe(15_000_000);
});

test('cash cannot be taken at a scholarship discount before the award', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->scholarship(Scholarship::factory()->create(['percent' => 60]))->create([
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::Assessed,
    ]);

    app(RecordCashPayment::class)->handle(userWithRole('finance-officer'), $application, 6_000_000);
})->throws(UnprocessableEntityHttpException::class);

// ── cash ────────────────────────────────────────────────────────────────────

test('cash uses the seat the student already holds, even when it is the last one', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 1]);
    $application = Application::factory()->create(['programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id]);
    $pending = checkout($application, 'transfer');

    $cash = app(RecordCashPayment::class)->handle(userWithRole('finance-officer'), $application->fresh(), 15_000_000);

    expect($cohort->fresh()?->seats_taken)->toBe(1)
        ->and($cohort->fresh()?->seats_reserved)->toBe(0)
        ->and($application->fresh()?->status)->toBe(ApplicationStatus::Enrolled)
        ->and($application->fresh()?->cohort_id)->toBe($cohort->id)
        ->and($pending->fresh()?->status)->toBe(PaymentStatus::Expired)
        ->and(SeatReservation::query()->where('payment_id', $cash->id)->first()?->status)->toBe(SeatReservationStatus::Converted)
        ->and(PaymentEvent::query()->where('payment_id', $cash->id)->where('event', 'paid')->count())->toBe(1);
});

// ── verify endpoint ─────────────────────────────────────────────────────────

function fakePaystackVerify(Payment $payment, string $status = 'success', ?int $amount = null): void
{
    config(['tfn.payment_gateway' => 'paystack', 'tfn.paystack.secret_key' => 'sk_test_x']);

    Http::fake(['*/transaction/verify/*' => Http::response([
        'status' => true,
        'data' => [
            'status' => $status,
            'reference' => $payment->gateway_reference,
            'amount' => $amount ?? $payment->amount_due_kobo,
            'currency' => 'NGN',
        ],
    ])]);
}

test('verify confirms a successful online payment once', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $payment = checkout($application);
    fakePaystackVerify($payment);

    foreach (range(1, 2) as $ignored) {
        $this->postJson("/api/v1/payments/{$payment->reference}/verify", ['email' => $application->email])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');
    }

    expect($cohort->fresh()?->seats_taken)->toBe(1);
    Http::assertSentCount(1);
});

test('verify does not confirm an unsuccessful or underpaid charge', function (string $status, ?int $amount): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $payment = checkout($application);
    fakePaystackVerify($payment, $status, $amount);

    $this->postJson("/api/v1/payments/{$payment->reference}/verify", ['email' => $application->email])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    expect(PaymentEvent::query()->where('payment_id', $payment->id)->where('event', 'webhook_received')->count())->toBe(1);
})->with([
    'declined' => ['failed', null],
    'underpaid' => ['success', 100],
]);

test('verify needs the applicant email or token and only works for online payments', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $payment = checkout($application, 'transfer');

    $this->postJson("/api/v1/payments/{$payment->reference}/verify")->assertUnprocessable();
    $this->postJson("/api/v1/payments/{$payment->reference}/verify", ['email' => 'else@example.com'])->assertNotFound();
    $this->postJson("/api/v1/payments/{$payment->reference}/verify", ['email' => $application->email])->assertStatus(409);
});
