<?php

declare(strict_types=1);

use App\Actions\Admin\Admissions\AllocateToCohort;
use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\Programme;
use App\Models\SeatReservation;
use App\Models\User;
use App\Notifications\CohortAllocationConfirmedNotification;
use App\Notifications\PaymentWindowReminderNotification;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

const ADMISSIONS = '/api/v1/admin/admissions';
const SCHOL_APPS = '/api/v1/admin/scholarship-applications';

// ── helpers ────────────────────────────────────────────────────────────────

function paidApplication(Cohort $cohort, bool $withCohort = false): Application
{
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'cohort_id' => $withCohort ? $cohort->id : null,
        'status' => ApplicationStatus::Paid,
    ]);

    if ($withCohort) {
        $cohort->increment('seats_taken');
        SeatReservation::query()->create([
            'cohort_id' => $cohort->id,
            'application_id' => $app->id,
            'payment_id' => null,
            'status' => SeatReservationStatus::Converted,
            'converted_at' => now('UTC'),
        ]);
    }

    return $app;
}

function awaitingPaymentApp(Cohort $cohort): Application
{
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::AwaitingPayment,
    ]);

    $payment = Payment::factory()->create([
        'application_id' => $app->id,
        'method' => PaymentMethod::Transfer,
        'status' => PaymentStatus::Pending,
        'fee_kobo' => 15000000,
        'discount_kobo' => 0,
        'amount_due_kobo' => 15000000,
        'expires_at' => now('UTC')->addMinutes(30),
    ]);

    $cohort->increment('seats_reserved');
    SeatReservation::query()->create([
        'cohort_id' => $cohort->id,
        'application_id' => $app->id,
        'payment_id' => $payment->id,
        'status' => SeatReservationStatus::Held,
        'expires_at' => now('UTC')->addMinutes(30),
    ]);

    return $app;
}

// ── permission / gate tests ─────────────────────────────────────────────────

test('awaiting-payment requires applications.view-any', function (): void {
    actingAsRole('finance-officer');
    $this->getJson(ADMISSIONS.'/awaiting-payment')->assertOk();
});

test('allocation-queue requires applications.view-any', function (): void {
    actingAsRole('admissions-officer');
    $this->getJson(ADMISSIONS.'/allocation-queue')->assertOk();
});

test('allocate requires cohorts.manage-seats', function (): void {
    seedRolesAndPermissions();
    Sanctum::actingAs(User::factory()->create(), ['*']); // no role = no permission
    $app = Application::factory()->create(['status' => ApplicationStatus::Paid]);
    $this->postJson(ADMISSIONS."/{$app->id}/allocate", ['cohort_id' => fake()->uuid()])->assertForbidden();
});

// ── awaiting payment list ───────────────────────────────────────────────────

test('awaiting-payment list returns only awaiting-payment applications', function (): void {
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create();

    $waiting = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'status' => ApplicationStatus::AwaitingPayment,
        'submitted_at' => now(),
    ]);
    Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'status' => ApplicationStatus::Paid,
        'submitted_at' => now(),
    ]);

    $this->getJson(ADMISSIONS.'/awaiting-payment')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $waiting->id);
});

test('awaiting-payment list supports search and filter', function (): void {
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create();
    $prog2 = Programme::factory()->create();

    Application::factory()->create([
        'name' => 'Alice Tester',
        'status' => ApplicationStatus::AwaitingPayment,
        'programme_id' => $cohort->programme_id,
        'submitted_at' => now(),
    ]);
    Application::factory()->create([
        'name' => 'Bob Other',
        'status' => ApplicationStatus::AwaitingPayment,
        'programme_id' => $prog2->id,
        'submitted_at' => now(),
    ]);

    $this->getJson(ADMISSIONS.'/awaiting-payment?q=Alice')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(ADMISSIONS.'/awaiting-payment?filter[programme_id]='.$cohort->programme_id)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(ADMISSIONS.'/awaiting-payment?sort=name')->assertOk();
    $this->getJson(ADMISSIONS.'/awaiting-payment?sort=bad_field')->assertUnprocessable();
    $this->getJson(ADMISSIONS.'/awaiting-payment?filter[nonexistent]=x')->assertUnprocessable();
    $this->getJson(ADMISSIONS.'/awaiting-payment?per_page=200')->assertUnprocessable();
});

// ── allocation queue list ───────────────────────────────────────────────────

test('allocation-queue returns paid applications without a cohort', function (): void {
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create();

    $queued = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'status' => ApplicationStatus::Paid,
        'cohort_id' => null,
        'submitted_at' => now(),
    ]);
    Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'status' => ApplicationStatus::Paid,
        'cohort_id' => $cohort->id,
        'submitted_at' => now(),
    ]);

    $this->getJson(ADMISSIONS.'/allocation-queue')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $queued->id);
});

// ── allocate ────────────────────────────────────────────────────────────────

test('allocating a paid application to an open cohort sets it to enrolled', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'status' => ApplicationStatus::Paid,
        'cohort_id' => null,
    ]);

    $this->postJson(ADMISSIONS."/{$app->id}/allocate", ['cohort_id' => $cohort->id])
        ->assertOk()
        ->assertJsonPath('data.status', 'enrolled');

    expect($app->refresh()->cohort_id)->toBe($cohort->id)
        ->and($cohort->refresh()->seats_taken)->toBe(1)
        ->and(auditCount('admissions.allocated'))->toBe(1);

    Notification::assertSentTo($app->fresh(), CohortAllocationConfirmedNotification::class);
});

test('allocating to a full cohort returns 409', function (): void {
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create(['seats_total' => 1, 'seats_taken' => 1]);
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'status' => ApplicationStatus::Paid,
        'cohort_id' => null,
    ]);

    $this->postJson(ADMISSIONS."/{$app->id}/allocate", ['cohort_id' => $cohort->id])
        ->assertConflict();
});

test('allocating to a closed cohort returns 409', function (): void {
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create(['status' => CohortStatus::Running, 'seats_total' => 10]);
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'status' => ApplicationStatus::Paid,
        'cohort_id' => null,
    ]);

    $this->postJson(ADMISSIONS."/{$app->id}/allocate", ['cohort_id' => $cohort->id])
        ->assertConflict();
});

test('allocating to a different programme returns 422', function (): void {
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $other = Programme::factory()->create();
    $app = Application::factory()->create(['programme_id' => $other->id, 'status' => ApplicationStatus::Paid]);

    $this->postJson(ADMISSIONS."/{$app->id}/allocate", ['cohort_id' => $cohort->id])
        ->assertUnprocessable();
});

test('allocating is idempotent — repeating succeeds without double-incrementing', function (): void {
    Notification::fake();
    $actor = actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'status' => ApplicationStatus::Enrolled,
        'cohort_id' => $cohort->id,
    ]);
    SeatReservation::query()->create([
        'cohort_id' => $cohort->id,
        'application_id' => $app->id,
        'status' => SeatReservationStatus::Converted,
        'converted_at' => now('UTC'),
    ]);
    $cohort->increment('seats_taken');

    app(AllocateToCohort::class)->handle($actor, $app, $cohort);

    expect($cohort->refresh()->seats_taken)->toBe(1);
});

// ── double-allocation race (SQLite: proves recheck logic, not true lock) ────

test('double-allocation: second call after first converts sees no seat decrease (SQLite: recheck only)', function (): void {
    // NOTE: SQLite ignores lockForUpdate; this proves the idempotency recheck, not the lock itself.
    // A MySQL run is required before go-live to prove the lock prevents a true race.
    Notification::fake();
    $actor = actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create(['seats_total' => 1]);
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'status' => ApplicationStatus::Paid,
    ]);

    app(AllocateToCohort::class)->handle($actor, $app, $cohort);

    expect($cohort->refresh()->seats_taken)->toBe(1);

    // Second call: idempotent — same cohort.
    app(AllocateToCohort::class)->handle($actor, $app->fresh(), $cohort->fresh());

    expect($cohort->refresh()->seats_taken)->toBe(1);
});

// ── reassign cohort ─────────────────────────────────────────────────────────

test('reassign-cohort changes the cohort pointer for an unpaid application', function (): void {
    actingAsRole('admissions-officer');
    $prog = Programme::factory()->create();
    $old = Cohort::factory()->create(['programme_id' => $prog->id, 'status' => CohortStatus::Running]);
    $new = Cohort::factory()->create(['programme_id' => $prog->id]);
    $app = Application::factory()->create([
        'programme_id' => $prog->id,
        'cohort_id' => $old->id,
        'status' => ApplicationStatus::AwaitingPayment,
    ]);

    $this->postJson(ADMISSIONS."/{$app->id}/reassign-cohort", ['cohort_id' => $new->id])
        ->assertOk()
        ->assertJsonPath('data.cohort_id', $new->id);

    expect(auditCount('admissions.cohort_reassigned'))->toBe(1);
});

// ── send reminder ───────────────────────────────────────────────────────────

test('remind sends a payment reminder and respects the 10-min cooldown', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create();
    $app = awaitingPaymentApp($cohort);

    $this->postJson(ADMISSIONS."/{$app->id}/remind")->assertOk();
    Notification::assertSentTo($app, PaymentWindowReminderNotification::class);

    // Second call within 10 minutes: rate limited.
    $this->postJson(ADMISSIONS."/{$app->id}/remind")->assertStatus(429);
});

// ── renew hold ──────────────────────────────────────────────────────────────

test('renew-hold extends the payment window', function (): void {
    actingAsRole('admissions-officer');
    $cohort = Cohort::factory()->create();
    $app = awaitingPaymentApp($cohort);

    $before = now()->addMinutes(5); // simulate a nearly-expired window

    Payment::query()
        ->where('application_id', $app->id)
        ->update(['expires_at' => $before]);
    SeatReservation::query()
        ->where('application_id', $app->id)
        ->update(['expires_at' => $before]);

    $this->postJson(ADMISSIONS."/{$app->id}/renew-hold")
        ->assertOk()
        ->assertJsonStructure(['data' => ['payment_id', 'expires_at']]);

    $newExpiry = Payment::query()->where('application_id', $app->id)->latest()->first()?->expires_at;
    expect($newExpiry?->gt($before))->toBeTrue();
    expect(auditCount('admissions.hold_renewed'))->toBe(1);
});

// ── cash collection ─────────────────────────────────────────────────────────

test('collect-cash records a paid payment and transitions the application', function (): void {
    Notification::fake();
    actingAsRole('finance-officer');
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'cohort_id' => null,
        'status' => ApplicationStatus::Submitted,
    ]);

    // fee_kobo = 15,000,000 (default from settings)
    $this->postJson(ADMISSIONS."/{$app->id}/collect-cash", ['amount' => '150000.00', 'note' => 'Collected at office'])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['payment_id', 'reference', 'status']]);

    expect($app->refresh()->status)->toBe(ApplicationStatus::Paid)
        ->and(Payment::query()->where('application_id', $app->id)->where('method', 'cash')->exists())->toBeTrue()
        ->and(auditCount('payments.cash_recorded'))->toBe(1);
});

test('collect-cash with wrong amount returns 422', function (): void {
    actingAsRole('finance-officer');
    $app = Application::factory()->create(['status' => ApplicationStatus::Submitted]);

    $this->postJson(ADMISSIONS."/{$app->id}/collect-cash", ['amount' => '100.00'])->assertUnprocessable();
});

// ── mark transfer paid ──────────────────────────────────────────────────────

test('mark-transfer-paid confirms the payment and transitions the application', function (): void {
    Notification::fake();
    actingAsRole('finance-officer');
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $app = awaitingPaymentApp($cohort);

    Payment::query()
        ->where('application_id', $app->id)
        ->update(['status' => PaymentStatus::AwaitingVerification->value]);

    $this->postJson(ADMISSIONS."/{$app->id}/mark-transfer-paid")
        ->assertOk()
        ->assertJsonPath('data.status', PaymentStatus::Paid->value);

    expect($app->refresh()->status)->toBe(ApplicationStatus::Enrolled);
});

// ── hold expiry command ─────────────────────────────────────────────────────

test('enrolments:expire-holds releases expired payment-less holds', function (): void {
    seedRolesAndPermissions();
    $cohort = Cohort::factory()->create(['seats_total' => 5, 'seats_reserved' => 1]);
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::AwaitingPayment,
    ]);

    SeatReservation::query()->create([
        'cohort_id' => $cohort->id,
        'application_id' => $app->id,
        'payment_id' => null,
        'status' => SeatReservationStatus::Held,
        'expires_at' => now('UTC')->subMinutes(1),
    ]);

    $this->artisan('enrolments:expire-holds')->assertExitCode(0);

    expect($cohort->refresh()->seats_reserved)->toBe(0)
        ->and(
            SeatReservation::query()
                ->where('application_id', $app->id)
                ->where('status', SeatReservationStatus::Released)
                ->exists()
        )->toBeTrue();
});

test('enrolments:expire-holds does not release non-expired holds or online holds', function (): void {
    seedRolesAndPermissions();
    $cohort = Cohort::factory()->create(['seats_total' => 5, 'seats_reserved' => 1]);
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id,
        'cohort_id' => $cohort->id,
        'status' => ApplicationStatus::AwaitingPayment,
    ]);

    SeatReservation::query()->create([
        'cohort_id' => $cohort->id,
        'application_id' => $app->id,
        'payment_id' => null,
        'status' => SeatReservationStatus::Held,
        'expires_at' => null, // online hold — no expiry
    ]);

    $this->artisan('enrolments:expire-holds')->assertExitCode(0);

    expect($cohort->refresh()->seats_reserved)->toBe(1); // unchanged
});
