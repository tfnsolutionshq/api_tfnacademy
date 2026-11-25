<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\PaymentEventType;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Jobs\ProcessPaystackWebhookJob;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Programme;
use App\Models\SeatReservation;
use App\Notifications\AdmissionsPaymentConfirmedNotification;
use App\Notifications\ApplicantPaymentConfirmedNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(SettingSeeder::class);
});

function paystackWebhookPayload(Payment $payment, string $event = 'charge.success', string $eventId = 'evt_9001'): array
{
    return [
        'event' => $event,
        'data' => [
            'id' => $eventId,
            'reference' => $payment->gateway_reference ?? $payment->reference,
            'amount' => $payment->amount_due_kobo,
            'currency' => $payment->currency,
            'status' => $event === 'charge.success' ? 'success' : 'failed',
            'paid_at' => '2026-11-20T12:00:00+00:00',
            'metadata' => [
                'payment_reference' => $payment->reference,
            ],
        ],
    ];
}

function signPaystackBody(string $rawBody): string
{
    $secret = (string) config('tfn.paystack.webhook_secret');

    return hash_hmac('sha512', $rawBody, $secret);
}

test('webhook rejects bad or missing hmac signature and leaves payment untouched', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $init = $this->postJson("/api/v1/applications/{$application->reference}/payments", ['method' => 'online'])
        ->assertCreated();

    $payment = Payment::query()->where('reference', $init->json('data.reference'))->firstOrFail();
    $raw = (string) json_encode(paystackWebhookPayload($payment), JSON_THROW_ON_ERROR);

    // Missing signature
    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], $raw)
        ->assertStatus(401)
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    // Bad signature
    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => 'tampered-signature',
    ], $raw)
        ->assertStatus(401);

    expect($payment->fresh()?->status)->toBe(PaymentStatus::Pending)
        ->and($cohort->fresh()?->seats_reserved)->toBe(1)
        ->and($cohort->fresh()?->seats_taken)->toBe(0);
});

test('valid webhook queues processing and returns 200 fast', function (): void {
    Queue::fake();

    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $init = $this->postJson("/api/v1/applications/{$application->reference}/payments", ['method' => 'online'])
        ->assertCreated();

    $payment = Payment::query()->where('reference', $init->json('data.reference'))->firstOrFail();
    $raw = (string) json_encode(paystackWebhookPayload($payment), JSON_THROW_ON_ERROR);

    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => signPaystackBody($raw),
    ], $raw)
        ->assertOk()
        ->assertJsonPath('data.received', true);

    Queue::assertPushed(ProcessPaystackWebhookJob::class);
});

test('valid webhook marks paid, converts seat, generates receipt, sends notifications, and is idempotent on replay', function (): void {
    Notification::fake();
    Storage::fake('local');

    $programme = Programme::factory()->create(['name' => 'Full-Stack Software Engineering']);
    $cohort = Cohort::factory()->create([
        'programme_id' => $programme->id,
        'seats_total' => 5,
        'seats_reserved' => 0,
        'seats_taken' => 0,
        'whatsapp_link' => 'https://chat.whatsapp.com/CohortInvite123',
    ]);
    $application = Application::factory()->create([
        'programme_id' => $programme->id,
        'cohort_id' => $cohort->id,
    ]);

    $init = $this->postJson("/api/v1/applications/{$application->reference}/payments", ['method' => 'online'])
        ->assertCreated();

    $payment = Payment::query()->where('reference', $init->json('data.reference'))->firstOrFail();
    $raw = (string) json_encode(paystackWebhookPayload($payment, 'charge.success', 'evt_unique_777'), JSON_THROW_ON_ERROR);
    $signature = signPaystackBody($raw);

    // First delivery
    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
    ], $raw)->assertOk();

    $payment->refresh();
    $reservation = SeatReservation::query()->where('payment_id', $payment->id)->firstOrFail();

    expect($payment->status)->toBe(PaymentStatus::Paid)
        ->and($payment->paid_at)->not->toBeNull()
        ->and($payment->receipt_path)->not->toBeNull()
        ->and($application->fresh()?->status)->toBe(ApplicationStatus::Enrolled)
        ->and($cohort->fresh()?->seats_reserved)->toBe(0)
        ->and($cohort->fresh()?->seats_taken)->toBe(1)
        ->and($reservation->status)->toBe(SeatReservationStatus::Converted)
        ->and(PaymentEvent::query()->where('gateway_event_id', 'evt_unique_777')->count())->toBe(1);

    Storage::disk('local')->assertExists((string) $payment->receipt_path);

    Notification::assertSentTo(
        $application,
        ApplicantPaymentConfirmedNotification::class,
        fn (ApplicantPaymentConfirmedNotification $n): bool => $n->whatsappLink === 'https://chat.whatsapp.com/CohortInvite123',
    );
    Notification::assertSentOnDemand(AdmissionsPaymentConfirmedNotification::class);

    // Replay same webhook event -> idempotent 200, no duplicate events or seat increments or notifications
    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
    ], $raw)
        ->assertOk()
        ->assertJsonPath('data.duplicate', true);

    expect($cohort->fresh()?->seats_taken)->toBe(1)
        ->and(PaymentEvent::query()->where('payment_id', $payment->id)->where('event', PaymentEventType::Paid)->count())->toBe(1);
    Notification::assertSentToTimes($application, ApplicantPaymentConfirmedNotification::class, 1);
});

test('failed webhook marks payment failed and releases held seat', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);

    $init = $this->postJson("/api/v1/applications/{$application->reference}/payments", ['method' => 'online'])
        ->assertCreated();

    $payment = Payment::query()->where('reference', $init->json('data.reference'))->firstOrFail();
    $raw = (string) json_encode(paystackWebhookPayload($payment, 'charge.failed', 'evt_fail_888'), JSON_THROW_ON_ERROR);

    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => signPaystackBody($raw),
    ], $raw)->assertOk();

    expect($payment->fresh()?->status)->toBe(PaymentStatus::Failed)
        ->and($cohort->fresh()?->seats_reserved)->toBe(0)
        ->and(SeatReservation::query()->where('payment_id', $payment->id)->first()?->status)
        ->toBe(SeatReservationStatus::Released);
});

test('receipt is only available for paid payments and signed receipt url expires', function (): void {
    $now = CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC');
    $this->travelTo($now);
    Notification::fake();
    Storage::fake('local');

    $application = Application::factory()->create(['email' => 'receipt@example.com']);
    $pendingPayment = Payment::factory()->transfer()->create([
        'application_id' => $application->id,
        'status' => PaymentStatus::Pending,
    ]);

    // Unpaid -> 409
    $this->getJson("/api/v1/payments/{$pendingPayment->reference}/receipt?email=receipt@example.com")
        ->assertStatus(409)
        ->assertJsonPath('code', 'CONFLICT');

    // Paid -> returns signed expiring URL
    $paidPayment = Payment::factory()->paid()->create([
        'application_id' => $application->id,
    ]);

    $receiptRes = $this->getJson("/api/v1/payments/{$paidPayment->reference}/receipt?email=receipt@example.com")
        ->assertOk();

    $signedUrl = (string) $receiptRes->json('data.url');
    expect($signedUrl)->toContain('signature=');

    // Download works before expiry
    $download = $this->get($signedUrl)->assertOk();
    expect($download->headers->get('content-type'))->toBe('application/pdf')
        ->and($download->getContent())->toStartWith('%PDF');

    // After expiry (16 minutes later) -> 403
    $this->travelTo($now->addMinutes(16));
    $this->getJson($signedUrl)
        ->assertStatus(403)
        ->assertJsonPath('code', 'FORBIDDEN');
});
