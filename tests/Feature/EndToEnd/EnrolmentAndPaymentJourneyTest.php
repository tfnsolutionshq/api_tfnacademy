<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\Programme;
use App\Models\PromoCode;
use App\Models\SeatReservation;
use Database\Seeders\LookupOptionSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\PromoCodeSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed([
        SettingSeeder::class,
        LookupOptionSeeder::class,
        ProgrammeSeeder::class,
        PromoCodeSeeder::class,
    ]);
});

test('end-to-end enrolment journey: browse -> apply -> promo -> transfer -> transfer-made -> online webhook -> paid -> receipt', function (): void {
    Notification::fake();
    Storage::fake('local');

    // 1. Browse programmes and verify initial seat availability
    $this->getJson('/api/v1/programmes?category=software')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta', 'links']);

    $detail = $this->getJson('/api/v1/programmes/fullstack')->assertOk();
    $initialSeats = (int) $detail->json('data.seats_available');
    expect($initialSeats)->toBeGreaterThanOrEqual(2);

    $programme = Programme::query()->where('slug', 'fullstack')->firstOrFail();
    $cohort = Cohort::query()->where('programme_id', $programme->id)->firstOrFail();

    // 2. Submit paid application for transfer path
    $app1Response = $this->postJson('/api/v1/applications', [
        'type' => 'paid',
        'programme_slug' => 'fullstack',
        'starting_point' => 'Beginner',
        'name' => 'Chinedu Eze',
        'gender' => 'Male',
        'dob' => '1999-04-12',
        'email' => 'chinedu.eze@example.com',
        'phone' => '0803 111 2233',
        'state' => 'Anambra',
        'address' => '14 Regina Caeli Road, Awka',
        'education_level' => 'University graduate',
        'current_status' => 'Working full-time',
        'heard_about' => 'Instagram',
        'environment' => 'inperson',
        'consent' => true,
    ])->assertCreated();

    $app1Ref = (string) $app1Response->json('data.reference');
    $app1Token = (string) $app1Response->json('data.status_token');
    expect($app1Response->json('data.status'))->toBe('submitted')
        ->and($cohort->fresh()?->seats_available)->toBe($initialSeats);

    // 3. Validate promo code TFN10 (10% off NGN 150,000 => NGN 15,000 discount, NGN 135,000 due)
    $this->postJson('/api/v1/promo-codes/validate', [
        'code' => 'TFN10',
        'application_reference' => $app1Ref,
    ])
        ->assertOk()
        ->assertJsonPath('data.discount_kobo', 1_500_000)
        ->assertJsonPath('data.total_due_kobo', 13_500_000);

    // 4. Initiate bank transfer payment with promo code -> seat held, application awaiting_payment
    $transferInit = $this->postJson("/api/v1/applications/{$app1Ref}/payments", [
        'method' => 'transfer',
        'promo_code' => 'TFN10',
        'token' => $app1Token,
    ])->assertCreated();

    $transferRef = (string) $transferInit->json('data.reference');
    expect($transferInit->json('data.status'))->toBe('pending')
        ->and($transferInit->json('data.amount_due_kobo'))->toBe(13_500_000)
        ->and($cohort->fresh()?->seats_reserved)->toBe(1)
        ->and($cohort->fresh()?->seats_taken)->toBe(0)
        ->and($cohort->fresh()?->seats_available)->toBe($initialSeats - 1)
        ->and(Application::query()->where('reference', $app1Ref)->firstOrFail()->status)->toBe(ApplicationStatus::AwaitingPayment);

    // 5. Mark transfer-made -> moves to awaiting_verification (never auto-paid)
    $transferMade = $this->postJson("/api/v1/payments/{$transferRef}/transfer-made", [
        'token' => $app1Token,
    ])->assertOk();

    expect($transferMade->json('data.status'))->toBe('awaiting_verification')
        ->and(Payment::query()->where('reference', $transferRef)->firstOrFail()->status)->toBe(PaymentStatus::AwaitingVerification)
        ->and($cohort->fresh()?->seats_reserved)->toBe(1)
        ->and($cohort->fresh()?->seats_taken)->toBe(0);

    // 6. Online path for second applicant -> initiate -> simulate verified Paystack webhook -> paid -> receipt
    $app2Response = $this->postJson('/api/v1/applications', [
        'type' => 'paid',
        'programme_slug' => 'fullstack',
        'starting_point' => 'Advanced',
        'name' => 'Amara Nwosu',
        'gender' => 'Female',
        'dob' => '2001-08-20',
        'email' => 'amara.nwosu@example.com',
        'phone' => '0809 444 5566',
        'state' => 'Enugu',
        'address' => '22 Independence Layout, Enugu',
        'education_level' => 'University student',
        'current_status' => 'In school or university',
        'heard_about' => 'Friend or family',
        'environment' => 'inperson',
        'consent' => true,
    ])->assertCreated();

    $app2Ref = (string) $app2Response->json('data.reference');
    $app2Token = (string) $app2Response->json('data.status_token');

    $onlineInit = $this->postJson("/api/v1/applications/{$app2Ref}/payments", [
        'method' => 'online',
        'token' => $app2Token,
    ])->assertCreated();

    $onlineRef = (string) $onlineInit->json('data.reference');
    $onlinePayment = Payment::query()->where('reference', $onlineRef)->firstOrFail();

    expect($cohort->fresh()?->seats_reserved)->toBe(2)
        ->and($cohort->fresh()?->seats_available)->toBe($initialSeats - 2);

    $webhookBody = (string) json_encode([
        'event' => 'charge.success',
        'data' => [
            'id' => 'evt_e2e_001',
            'reference' => $onlinePayment->gateway_reference ?? $onlinePayment->reference,
            'amount' => $onlinePayment->amount_due_kobo,
            'currency' => $onlinePayment->currency,
            'status' => 'success',
            'paid_at' => '2026-11-20T12:00:00+00:00',
            'metadata' => [
                'payment_reference' => $onlinePayment->reference,
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $signature = hash_hmac('sha512', $webhookBody, (string) config('tfn.paystack.webhook_secret'));

    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
    ], $webhookBody)->assertOk();

    $app2 = Application::query()->where('reference', $app2Ref)->firstOrFail();
    $onlinePayment->refresh();
    $cohort->refresh();

    expect($onlinePayment->status)->toBe(PaymentStatus::Paid)
        ->and($app2->status)->toBe(ApplicationStatus::Enrolled)
        ->and($cohort->seats_reserved)->toBe(1)
        ->and($cohort->seats_taken)->toBe(1)
        ->and($cohort->seats_available)->toBe($initialSeats - 2)
        ->and(SeatReservation::query()->where('payment_id', $onlinePayment->id)->firstOrFail()->status)->toBe(SeatReservationStatus::Converted)
        ->and(PromoCode::query()->byCode('TFN10')->firstOrFail()->redemptions_count)->toBe(1);

    // 7. Retrieve receipt signed URL and download PDF
    $receiptUrlResponse = $this->getJson("/api/v1/payments/{$onlineRef}/receipt?token={$app2Token}")
        ->assertOk();

    $signedUrl = (string) $receiptUrlResponse->json('data.url');
    expect($signedUrl)->toContain('/receipt/download');

    $pdfResponse = $this->get($signedUrl);
    $pdfResponse->assertOk();
    expect($pdfResponse->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($pdfResponse->getContent())->toStartWith('%PDF');
});
