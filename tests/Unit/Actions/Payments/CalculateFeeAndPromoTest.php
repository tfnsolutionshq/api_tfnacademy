<?php

declare(strict_types=1);

use App\Actions\Payments\CalculateFee;
use App\Actions\Payments\MarkScholarshipEnrolled;
use App\Actions\Payments\RedeemPromoCode;
use App\Enums\ApplicationStatus;
use App\Enums\PromoCodeType;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PromoCode;
use App\Models\Scholarship;
use App\Models\SeatReservation;
use App\Models\User;
use App\Services\Payments\PaystackGateway;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('calculate fee handles percent rounding, flat capped at fee, cohort override, and partial scholarship', function (): void {
    $calc = app(CalculateFee::class);

    $cohort = Cohort::factory()->create(['fee_kobo' => 15_000_000]);
    $paidApp = Application::factory()->create(['cohort_id' => $cohort->id]);

    // 15% of 15,000,000 = 2,250,000; due = 12,750,000
    $percentPromo = PromoCode::factory()->create(['type' => PromoCodeType::Percent, 'value' => 15]);
    $resPercent = $calc->handle($paidApp, $percentPromo);
    expect($resPercent['fee']->kobo())->toBe(15_000_000)
        ->and($resPercent['discount']->kobo())->toBe(2_250_000)
        ->and($resPercent['amount_due']->kobo())->toBe(12_750_000);

    // Odd kobo rounding: 15% of 1005 = 150.75 -> 151
    $oddCohort = Cohort::factory()->create(['fee_kobo' => 1_005]);
    $oddApp = Application::factory()->create(['cohort_id' => $oddCohort->id]);
    $resOdd = $calc->handle($oddApp, $percentPromo);
    expect($resOdd['discount']->kobo())->toBe(151)
        ->and($resOdd['amount_due']->kobo())->toBe(854);

    // Flat greater than fee -> capped at fee, due = 0 (never negative)
    $bigFlatPromo = PromoCode::factory()->flat(20_000_000)->create();
    $resFlat = $calc->handle($paidApp, $bigFlatPromo);
    expect($resFlat['discount']->kobo())->toBe(15_000_000)
        ->and($resFlat['amount_due']->kobo())->toBe(0);

    // Partial scholarship (60% covered -> fee reduced to 40% = 6,000,000), plus 10% promo on balance -> 600,000 discount -> 5,400,000 due
    $womenScholarship = Scholarship::factory()->create(['code' => 'women', 'percent' => 60]);
    $schApp = Application::factory()->scholarship($womenScholarship)->create([
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::Awarded,
    ]);
    $tenPercent = PromoCode::factory()->create(['type' => PromoCodeType::Percent, 'value' => 10]);
    $resSch = $calc->handle($schApp, $tenPercent);

    expect($resSch['base_fee']->kobo())->toBe(15_000_000)
        ->and($resSch['scholarship_coverage']->kobo())->toBe(9_000_000)
        ->and($resSch['fee']->kobo())->toBe(6_000_000)
        ->and($resSch['discount']->kobo())->toBe(600_000)
        ->and($resSch['amount_due']->kobo())->toBe(5_400_000);
});

test('redeem promo code increments counter transactionally and enforces max redemptions and dates', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC'));
    $action = app(RedeemPromoCode::class);

    $promo = PromoCode::factory()->create([
        'max_redemptions' => 1,
        'redemptions_count' => 0,
        'starts_at' => CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'),
        'expires_at' => CarbonImmutable::parse('2026-11-20 14:00:00', 'UTC'),
    ]);

    $app1 = Application::factory()->create();
    $payment1 = Payment::factory()->create(['application_id' => $app1->id]);

    $redemption = $action->handle($promo, $payment1, $app1, 1_500_000);
    expect($redemption->discount_kobo)->toBe(1_500_000)
        ->and($promo->fresh()?->redemptions_count)->toBe(1);

    $app2 = Application::factory()->create();
    $payment2 = Payment::factory()->create(['application_id' => $app2->id]);

    expect(fn () => $action->handle($promo, $payment2, $app2, 1_500_000))
        ->toThrow(ValidationException::class);
});

test('mark scholarship enrolled converts 100 percent awarded scholarship without payment', function (): void {
    $cohort = Cohort::factory()->create(['seats_total' => 5, 'seats_reserved' => 0, 'seats_taken' => 0]);
    $merit = Scholarship::factory()->create(['code' => 'merit', 'percent' => 100]);
    $application = Application::factory()->scholarship($merit)->create([
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::Awarded,
    ]);
    $actor = User::factory()->create();

    $enrolled = app(MarkScholarshipEnrolled::class)->handle($application, $actor, '100% merit award confirmed');

    expect($enrolled->status)->toBe(ApplicationStatus::Enrolled)
        ->and($cohort->fresh()?->seats_taken)->toBe(1)
        ->and(Payment::query()->where('application_id', $application->id)->count())->toBe(0)
        ->and(SeatReservation::query()->where('application_id', $application->id)->first()?->status)->toBe(SeatReservationStatus::Converted);

    // Partial scholarship cannot skip payment
    $partial = Scholarship::factory()->create(['code' => 'women', 'percent' => 60]);
    $partialApp = Application::factory()->scholarship($partial)->create([
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::Awarded,
    ]);

    expect(fn () => app(MarkScholarshipEnrolled::class)->handle($partialApp, $actor))
        ->toThrow(DomainException::class);

    // Full cohort returns 409
    $cohort->update(['seats_taken' => 5]);
    $anotherFullApp = Application::factory()->scholarship($merit)->create([
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::Awarded,
    ]);

    expect(fn () => app(MarkScholarshipEnrolled::class)->handle($anotherFullApp, $actor))
        ->toThrow(ConflictHttpException::class);
});

test('payment events are append-only and cannot be updated or deleted', function (): void {
    $event = PaymentEvent::factory()->create();

    expect(fn () => $event->update(['to_status' => 'paid']))->toThrow(LogicException::class)
        ->and(fn () => $event->delete())->toThrow(LogicException::class);
});

test('paystack gateway initializes, verifies, and validates hmac signatures', function (): void {
    config([
        'tfn.paystack.secret_key' => 'sk_test_secret_123',
        'tfn.paystack.webhook_secret' => 'whsec_test_123',
        'tfn.paystack.base_url' => 'https://api.paystack.co',
    ]);

    Http::fake([
        'https://api.paystack.co/transaction/initialize' => Http::response([
            'status' => true,
            'message' => 'Authorization URL created',
            'data' => [
                'authorization_url' => 'https://checkout.paystack.com/abc123',
                'access_code' => 'acc_123',
                'reference' => 'PAY-123456',
            ],
        ], 200),
        'https://api.paystack.co/transaction/verify/PAY-123456' => Http::response([
            'status' => true,
            'data' => [
                'status' => 'success',
                'reference' => 'PAY-123456',
                'amount' => 15_000_000,
                'currency' => 'NGN',
                'paid_at' => '2026-11-20T12:00:00.000Z',
            ],
        ], 200),
    ]);

    $gateway = app(PaystackGateway::class);
    $application = Application::factory()->create(['email' => 'learner@example.com']);
    $payment = Payment::factory()->create([
        'application_id' => $application->id,
        'reference' => 'PAY-123456',
        'amount_due_kobo' => 15_000_000,
    ]);

    $init = $gateway->initialize($payment, $application, 'https://tfnacademy.ng/callback');
    expect($init->gateway)->toBe('paystack')
        ->and($init->gatewayReference)->toBe('PAY-123456')
        ->and($init->authorizationUrl)->toBe('https://checkout.paystack.com/abc123');

    // Configured default PAYSTACK_CALLBACK_URL is sent when request callbackUrl is omitted
    config(['tfn.paystack.callback_url' => 'https://tfnacademy.ng/payment/callback']);
    $gateway->initialize($payment, $application);
    Http::assertSent(fn ($request): bool => $request->url() === 'https://api.paystack.co/transaction/initialize'
        && ($request['callback_url'] ?? null) === 'https://tfnacademy.ng/payment/callback');

    $verify = $gateway->verify('PAY-123456');
    expect($verify->verified)->toBeTrue()
        ->and($verify->amountKobo)->toBe(15_000_000)
        ->and($verify->currency)->toBe('NGN');

    $raw = '{"event":"charge.success","data":{"id":999}}';
    $validSig = hash_hmac('sha512', $raw, 'whsec_test_123');

    expect($gateway->validateWebhookSignature($raw, $validSig))->toBeTrue()
        ->and($gateway->validateWebhookSignature($raw, 'invalid-signature'))->toBeFalse()
        ->and($gateway->validateWebhookSignature($raw, null))->toBeFalse();
});
