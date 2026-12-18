<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\ApplicationCode;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\Programme;
use App\Models\PromoCode;
use App\Models\SeatReservation;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

const PAY_TOKEN = 'payment-status-token-0123456789';

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    config(['tfn.payment_gateway' => 'fake']);
    seedRolesAndPermissions();
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->programme = Programme::factory()->create();
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'seats_total' => 2]);
    $this->student = userWithRole('student', ['email' => 'ada@gmail.com']);
    $this->application = payable(['email' => 'ada@gmail.com']);
});

/** @param array<string, mixed> $overrides */
function payable(array $overrides = []): Application
{
    return Application::factory()->create([
        'programme_id' => test()->programme->id,
        'cohort_id' => test()->cohort->id,
        'status_token_hash' => Application::hashStatusToken(PAY_TOKEN),
        ...$overrides,
    ]);
}

function startUrl(?Application $application = null): string
{
    return '/api/v1/student/applications/'.($application ?? test()->application)->reference.'/payments';
}

function signIn(?User $user = null): void
{
    Sanctum::actingAs($user ?? test()->student);
}

test('the server sets the amount, whatever the request says, using the saved code', function (string $method): void {
    $code = PromoCode::factory()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10]);
    ApplicationCode::query()->create(['application_id' => $this->application->id, 'promo_code_id' => $code->id]);
    signIn();

    $this->postJson(startUrl(), ['method' => $method, 'amount' => 1, 'amount_kobo' => 1, 'amount_due_kobo' => 1, 'promo_code' => 'NOPE'])
        ->assertCreated()
        ->assertJsonPath('data.amount_kobo', 13_500_000)
        ->assertJsonPath('data.amount', '135000.00')
        ->assertJsonPath('data.code', 'TEN');

    expect($code->refresh()->redemptions_count)->toBe(1);
})->with(['online', 'transfer', 'cash']);

test('a double submit returns the same payment and redeems the code once', function (string $method, bool $withKey): void {
    $code = PromoCode::factory()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10, 'max_redemptions' => 1]);
    ApplicationCode::query()->create(['application_id' => $this->application->id, 'promo_code_id' => $code->id]);
    signIn();
    $headers = $withKey ? ['Idempotency-Key' => 'click-1'] : [];

    $first = $this->postJson(startUrl(), ['method' => $method], $headers)->assertCreated();
    $second = $this->postJson(startUrl(), ['method' => $method], $headers)->assertSuccessful();

    expect($second->json('data.reference'))->toBe($first->json('data.reference'))
        ->and($second->json('data.authorization_url'))->toBe($first->json('data.authorization_url'))
        ->and(Payment::query()->count())->toBe(1)
        ->and($code->refresh()->redemptions_count)->toBe(1)
        ->and(SeatReservation::query()->where('status', SeatReservationStatus::Held)->count())->toBe(1);
})->with(['online', 'transfer', 'cash'])->with([false, true]);

test('an idempotency key reused for something else is refused and is private to its owner', function (): void {
    signIn();
    $this->postJson(startUrl(), ['method' => 'transfer'], ['Idempotency-Key' => 'k'])->assertCreated();
    $this->postJson(startUrl(), ['method' => 'cash'], ['Idempotency-Key' => 'k'])->assertConflict();

    $eve = userWithRole('student', ['email' => 'eve@gmail.com']);
    $hers = payable(['email' => 'eve@gmail.com']);
    signIn($eve);

    $this->postJson(startUrl($hers), ['method' => 'transfer'], ['Idempotency-Key' => 'k'])->assertCreated()
        ->assertJsonPath('data.application_reference', $hers->reference);
});

test('another student\'s application and payments are 404 everywhere', function (): void {
    signIn();
    $reference = $this->postJson(startUrl(), ['method' => 'transfer'])->json('data.reference');
    signIn(userWithRole('student', ['email' => 'eve@gmail.com']));

    $this->postJson(startUrl(), ['method' => 'online'])->assertNotFound();
    $this->postJson("/api/v1/student/payments/{$reference}/transfer-made")->assertNotFound();
    $this->deleteJson("/api/v1/student/payments/{$reference}")->assertNotFound();
    $this->getJson("/api/v1/student/payments/{$reference}/receipt")->assertNotFound();
    expect($this->getJson('/api/v1/student/payments')->assertOk()->json('data'))->toBe([])
        ->and(Payment::query()->sole()->status)->toBe(PaymentStatus::Pending);
});

test('a paid or fully covered application cannot be paid again', function (ApplicationStatus $status): void {
    $this->application->update(['status' => $status]);
    signIn();

    foreach (['online', 'transfer', 'cash'] as $method) {
        $this->postJson(startUrl(), ['method' => $method])->assertConflict()->assertJsonPath('message', 'This application has already been paid.');
    }

    expect(Payment::query()->count())->toBe(0);
})->with([ApplicationStatus::Paid, ApplicationStatus::Enrolled]);

test('after a hold expires a new payment holds a seat again, unless the cohort is full', function (): void {
    signIn();
    $this->postJson(startUrl(), ['method' => 'transfer'])->assertCreated();
    $this->travel(31)->minutes();
    $this->artisan('payments:expire-windows')->assertSuccessful();

    $this->postJson(startUrl(), ['method' => 'transfer'])->assertCreated();
    expect($this->cohort->refresh()->seats_reserved)->toBe(1);

    $this->travel(31)->minutes();
    $this->artisan('payments:expire-windows')->assertSuccessful();
    $this->cohort->refresh()->update(['seats_taken' => 2]);

    $this->postJson(startUrl(), ['method' => 'transfer'])->assertConflict();
    $this->postJson(startUrl(), ['method' => 'cash'])->assertConflict();
    expect(Payment::query()->count())->toBe(2);
});

test('a cash claim says cash, holds the seat for the window only, and can be cancelled', function (): void {
    $code = PromoCode::factory()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10]);
    ApplicationCode::query()->create(['application_id' => $this->application->id, 'promo_code_id' => $code->id]);
    signIn();

    $reference = $this->postJson(startUrl(), ['method' => 'cash'])->assertCreated()
        ->assertJsonPath('data.method', 'cash')
        ->assertJsonPath('data.status', 'awaiting_verification')
        ->assertJsonPath('data.status_label', 'Awaiting cash confirmation')
        ->assertJsonPath('data.message', 'Pay NGN 135000.00 in cash at our office. Our team will then confirm it.')
        ->assertJsonMissingPath('data.narration')
        ->assertJsonMissingPath('data.bank')
        ->json('data.reference');

    $this->getJson('/api/v1/student/applications/'.$this->application->reference)
        ->assertJsonPath('data.pending_claims', ['bank_transfer' => false, 'cash' => true])
        ->assertJsonPath('data.hold.held', true);
    $this->postJson(startUrl(), ['method' => 'online'])->assertConflict();

    $this->travel(31)->minutes();
    $this->artisan('enrolments:expire-holds')->assertSuccessful();
    expect($this->cohort->refresh()->seats_reserved)->toBe(0)
        ->and(Payment::query()->sole()->status)->toBe(PaymentStatus::AwaitingVerification);

    $this->deleteJson("/api/v1/student/payments/{$reference}")->assertOk()->assertJsonPath('data.status_label', 'Cancelled');
    $this->deleteJson("/api/v1/student/payments/{$reference}")->assertOk();
    expect($code->refresh()->redemptions_count)->toBe(0)
        ->and(auditCount('payment.cash_declared'))->toBe(1)
        ->and(auditCount('payment.cash_claim_cancelled'))->toBe(1);

    $this->postJson(startUrl(), ['method' => 'online'])->assertCreated();
});

test('cancelling releases the seat the claim held', function (): void {
    signIn();
    $reference = $this->postJson(startUrl(), ['method' => 'cash'])->json('data.reference');
    $this->deleteJson("/api/v1/student/payments/{$reference}")->assertOk();

    expect($this->cohort->refresh()->seats_reserved)->toBe(0);
});

test('only a cash claim can be cancelled', function (): void {
    signIn();
    $reference = $this->postJson(startUrl(), ['method' => 'transfer'])->json('data.reference');

    $this->deleteJson("/api/v1/student/payments/{$reference}")->assertConflict();
});

test('without an account cash can be declared and cancelled with proof only', function (): void {
    $url = '/api/v1/applicant/applications/'.$this->application->reference.'/payments';
    $proof = ['X-Application-Token' => PAY_TOKEN];

    $this->postJson($url, ['method' => 'cash'])->assertUnprocessable();
    $this->postJson($url, ['method' => 'cash'], ['X-Applicant-Email' => 'eve@gmail.com'])->assertNotFound();
    $this->postJson($url, ['method' => 'online'], $proof)->assertUnprocessable();
    $reference = $this->postJson($url, ['method' => 'cash'], $proof)->assertCreated()->json('data.reference');
    $this->postJson($url, ['method' => 'cash'], $proof)->assertOk();

    $other = payable(['email' => 'eve@gmail.com']);
    $this->deleteJson('/api/v1/applicant/applications/'.$other->reference."/payments/{$reference}", [], $proof)->assertNotFound();
    $this->deleteJson("{$url}/{$reference}", [], $proof)->assertOk();
    expect(Payment::query()->count())->toBe(1);
});

test('history follows the list rules and shows only my payments', function (): void {
    Payment::factory()->create(['application_id' => payable(['email' => 'eve@gmail.com'])->id]);
    signIn();
    $this->postJson(startUrl(), ['method' => 'transfer']);

    expect($this->getJson('/api/v1/student/payments')->assertOk()->json('data.*.method'))->toBe(['transfer'])
        ->and($this->getJson('/api/v1/student/payments?filter[method]=cash')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/student/payments?filter[status]=pending&sort=-amount')->json('data'))->toHaveCount(1);

    $this->getJson('/api/v1/student/payments?sort=reference')->assertUnprocessable();
    $this->getJson('/api/v1/student/payments?per_page=101')->assertUnprocessable();
});

test('a receipt needs a confirmed payment of my own', function (): void {
    signIn();
    $reference = $this->postJson(startUrl(), ['method' => 'transfer'])->json('data.reference');
    $this->getJson("/api/v1/student/payments/{$reference}/receipt")->assertForbidden();

    $this->postJson("/api/v1/student/payments/{$reference}/transfer-made")->assertOk()
        ->assertJsonPath('data.status_label', 'Awaiting transfer confirmation');
    $this->getJson("/api/v1/student/payments/{$reference}/receipt")->assertForbidden();

    Payment::query()->sole()->update(['status' => PaymentStatus::Paid, 'paid_at' => now()]);
    $url = $this->getJson("/api/v1/student/payments/{$reference}/receipt")->assertOk()->json('data.url');

    $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(str_replace('signature=', 'signature=0', $url))->assertForbidden();
});

test('the existing admin confirm still completes a transfer a student reported', function (): void {
    signIn();
    $reference = $this->postJson(startUrl(), ['method' => 'transfer'])->json('data.reference');
    $this->postJson("/api/v1/student/payments/{$reference}/transfer-made")->assertOk();
    $payment = Payment::query()->sole();

    actingAsRole('finance-officer');
    $this->postJson("/api/v1/admin/payments/{$payment->id}/confirm-transfer", ['amount' => '150000', 'narration' => $payment->narration])->assertOk();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($this->application->refresh()->status)->toBe(ApplicationStatus::Enrolled)
        ->and($this->cohort->refresh()->seats_taken)->toBe(1);
});

test('finance confirms a cash claim at its discounted amount, once', function (): void {
    $code = PromoCode::factory()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10]);
    ApplicationCode::query()->create(['application_id' => $this->application->id, 'promo_code_id' => $code->id]);
    signIn();
    $this->postJson(startUrl(), ['method' => 'cash'])->assertCreated();
    $payment = Payment::query()->sole();
    $url = "/api/v1/admin/payments/{$payment->id}/confirm-cash";

    signIn();
    $this->postJson($url)->assertForbidden();

    actingAsRole('finance-officer');
    $this->getJson('/api/v1/admin/finance/kpis')->assertOk()->assertJsonPath('data.transfers_to_confirm.count', 0);
    $this->postJson("/api/v1/admin/payments/{$payment->id}/confirm-transfer")->assertUnprocessable();
    $this->postJson($url, ['amount' => '150000'])->assertUnprocessable();
    $this->postJson($url, ['amount' => '135000'])->assertOk();
    $this->postJson($url)->assertOk();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Paid)
        ->and($this->application->refresh()->status)->toBe(ApplicationStatus::Enrolled)
        ->and($this->cohort->refresh()->seats_taken)->toBe(1)
        ->and($this->cohort->seats_reserved)->toBe(0)
        ->and($code->refresh()->redemptions_count)->toBe(1)
        ->and(auditCount('payment.marked_paid'))->toBe(1);
});

test('a cancelled claim cannot be confirmed', function (): void {
    signIn();
    $reference = $this->postJson(startUrl(), ['method' => 'cash'])->json('data.reference');
    $this->deleteJson("/api/v1/student/payments/{$reference}")->assertOk();

    actingAsRole('finance-officer');
    $this->postJson('/api/v1/admin/payments/'.Payment::query()->sole()->id.'/confirm-cash')->assertConflict();
});
