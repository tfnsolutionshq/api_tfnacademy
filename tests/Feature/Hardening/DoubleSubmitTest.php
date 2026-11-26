<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;
use App\Models\SeatReservation;
use App\Models\Setting;
use Illuminate\Support\Facades\Notification;

/*
 * Every payment and allocation action sent twice must take effect once.
 * SQLite ignores row locks, so this proves repeats, not simultaneous requests.
 */

beforeEach(function (): void {
    Notification::fake();
    actingAsRole('super-admin');
});

function paidUnplaced(Cohort $cohort): Application
{
    return Application::factory()->create(['programme_id' => $cohort->programme_id, 'status' => ApplicationStatus::Paid]);
}

/**
 * An applicant waiting on a bank transfer with a held seat.
 */
function heldTransfer(Cohort $cohort, PaymentStatus $status = PaymentStatus::Pending): Payment
{
    $application = Application::factory()->create([
        'programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id, 'status' => ApplicationStatus::AwaitingPayment,
    ]);
    $payment = Payment::factory()->transfer()->create(['application_id' => $application->id, 'status' => $status]);
    $cohort->increment('seats_reserved');
    SeatReservation::query()->create([
        'cohort_id' => $cohort->id, 'application_id' => $application->id, 'payment_id' => $payment->id,
        'status' => SeatReservationStatus::Held, 'expires_at' => now()->addMinutes(30),
    ]);

    return $payment;
}

/**
 * @return array{int, int} [reserved, taken]
 */
function seats(Cohort $cohort): array
{
    $cohort->refresh();

    return [$cohort->seats_reserved, $cohort->seats_taken];
}

test('allocating twice takes one seat, and a placed learner cannot be allocated to a second cohort', function (): void {
    $first = Cohort::factory()->create();
    $second = Cohort::factory()->create(['programme_id' => $first->programme_id]);
    $application = paidUnplaced($first);
    $url = "/api/v1/admin/admissions/{$application->id}/allocate";

    $this->postJson($url, ['cohort_id' => $first->id])->assertOk();
    $this->postJson($url, ['cohort_id' => $first->id])->assertOk();

    expect(seats($first))->toBe([0, 1])
        ->and(auditCount('admissions.allocated'))->toBe(1);

    $this->postJson($url, ['cohort_id' => $second->id])->assertConflict();

    expect(seats($second))->toBe([0, 0])
        ->and($application->refresh()->cohort_id)->toBe($first->id);
});

test('recording cash twice creates one payment and one seat', function (): void {
    $cohort = Cohort::factory()->create();
    $application = heldTransfer($cohort)->application;
    $url = "/api/v1/admin/admissions/{$application->id}/collect-cash";

    $this->postJson($url, ['amount' => '150000'])->assertSuccessful();
    $this->postJson($url, ['amount' => '150000'])->assertConflict();

    expect(Payment::query()->where('method', PaymentMethod::Cash->value)->count())->toBe(1)
        ->and(seats($cohort))->toBe([0, 1]);
});

test('confirming a reported transfer twice, by either route, places the learner once', function (): void {
    $cohort = Cohort::factory()->create();
    $payment = heldTransfer($cohort, PaymentStatus::AwaitingVerification);

    $this->postJson("/api/v1/admin/payments/{$payment->id}/confirm-transfer")->assertSuccessful();
    $this->postJson("/api/v1/admin/payments/{$payment->id}/confirm-transfer")->assertSuccessful();
    $this->postJson("/api/v1/admin/admissions/{$payment->application_id}/mark-transfer-paid");

    expect(Payment::query()->where('application_id', $payment->application_id)->where('status', 'paid')->count())->toBe(1)
        ->and(seats($cohort))->toBe([0, 1])
        ->and(SeatReservation::query()->where('application_id', $payment->application_id)->count())->toBe(1);
});

test('renewing a hold twice keeps one reservation and uses the configured window', function (): void {
    $this->travelTo('2027-03-15 12:00:00');
    Setting::factory()->create(['key' => 'payment_window_minutes', 'value' => '45', 'type' => 'integer']);
    $cohort = Cohort::factory()->create();
    $payment = heldTransfer($cohort);
    $url = "/api/v1/admin/admissions/{$payment->application_id}/renew-hold";

    $this->postJson($url)->assertSuccessful();
    $this->postJson($url)->assertSuccessful();

    expect(seats($cohort))->toBe([1, 0])
        ->and(SeatReservation::query()->where('application_id', $payment->application_id)->count())->toBe(1)
        ->and($payment->refresh()->expires_at->toDateTimeString())->toBe('2027-03-15 12:45:00');
});

test('awarding a scholarship twice creates one award', function (int $percent): void {
    $scholarship = Scholarship::factory()->create(['percent' => $percent, 'eligibility_rule' => null]);
    $application = Application::factory()->scholarship($scholarship)->create(['status' => ApplicationStatus::Assessed]);
    ScholarshipApplicationDetail::factory()->create([
        'application_id' => $application->id, 'test_score' => 90, 'test_pass_mark' => 70,
    ]);
    $url = "/api/v1/admin/scholarship-applications/{$application->id}/award";

    $this->postJson($url)->assertSuccessful();
    $this->postJson($url)->assertUnprocessable();

    expect(auditCount($percent === 100 ? 'scholarships.awarded_full' : 'scholarships.awarded_partial'))->toBe(1)
        ->and($percent === 100
            ? Payment::query()->where('application_id', $application->id)->count()
            : PromoCode::query()->where('application_id', $application->id)->count())->toBe(1);
})->with([100, 50]);
