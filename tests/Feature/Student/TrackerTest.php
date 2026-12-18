<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\CohortStatus;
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
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

const TRACKER_TOKEN = 'tracker-status-token-0123456789';

beforeEach(function (): void {
    Notification::fake();
    seedRolesAndPermissions();
    $this->programme = Programme::factory()->create();
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'seats_total' => 5]);
    $this->student = userWithRole('student', ['email' => 'ada@gmail.com']);
    $this->application = trackedApplication(['email' => 'ada@gmail.com']);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function trackedApplication(array $overrides = []): Application
{
    return Application::factory()->create([
        'programme_id' => test()->programme->id,
        'cohort_id' => test()->cohort->id,
        'status_token_hash' => Application::hashStatusToken(TRACKER_TOKEN),
        ...$overrides,
    ]);
}

function mine(string $suffix = '', ?Application $application = null): string
{
    return '/api/v1/student/applications/'.($application ?? test()->application)->reference.$suffix;
}

function theirs(string $suffix = '', ?Application $application = null): string
{
    return '/api/v1/applicant/applications/'.($application ?? test()->application)->reference.$suffix;
}

/**
 * @return array<string, string>
 */
function proof(): array
{
    return ['X-Application-Token' => TRACKER_TOKEN];
}

/** Starts a real payment through the existing public endpoint. */
function pay(string $method = 'transfer', array $extra = []): Payment
{
    $reference = test()->postJson('/api/v1/applications/'.test()->application->reference.'/payments', ['method' => $method, ...$extra])
        ->assertSuccessful()->json('data.reference');

    return Payment::query()->where('reference', $reference)->firstOrFail();
}

/** @return list<array{0: string, 1: string}> */
function trackerCalls(): array
{
    return [
        ['GET', ''], ['GET', '/cohorts'], ['PUT', '/cohort'], ['PUT', '/code'], ['DELETE', '/code'], ['POST', '/renew-hold'],
    ];
}

/* ---- view ---- */

test('the tracker shows step, amounts, hold and cohort, without personal data', function (): void {
    Sanctum::actingAs($this->student);

    $this->getJson(mine())->assertOk()
        ->assertJsonPath('data.step.current', 'payment')
        ->assertJsonPath('data.step.steps.0.state', 'done')
        ->assertJsonPath('data.amount_due_kobo', 15_000_000)
        ->assertJsonPath('data.hold.held', false)
        ->assertJsonPath('data.preferred_cohort.id', $this->cohort->id)
        ->assertJsonPath('data.pending_claims', ['bank_transfer' => false, 'cash' => false])
        ->assertJsonMissingPath('data.email')
        ->assertJsonMissingPath('data.phone');

    $this->freezeSecond();
    $payment = pay();

    $this->getJson(mine())->assertOk()
        ->assertJsonPath('data.hold.held', true)
        ->assertJsonPath('data.hold.seconds_remaining', 1800)
        ->assertJsonPath('data.hold.hold_expires_at', now()->addMinutes(30)->toIso8601String())
        ->assertJsonPath('data.payment.reference', $payment->reference);

    $this->postJson("/api/v1/payments/{$payment->reference}/transfer-made")->assertOk();

    $this->getJson(mine())
        ->assertJsonPath('data.pending_claims.bank_transfer', true)
        ->assertJsonPath('data.hold.hold_expires_at', null)
        ->assertJsonPath('data.actions.can_apply_code', false);
});

test('the step follows the application status', function (ApplicationStatus $status, ?string $step): void {
    $this->application->update(['status' => $status]);
    Sanctum::actingAs($this->student);

    $this->getJson(mine())->assertOk()->assertJsonPath('data.step.current', $step);
})->with([
    [ApplicationStatus::Paid, 'cohort'],
    [ApplicationStatus::Enrolled, 'start_learning'],
    [ApplicationStatus::Withdrawn, null],
]);

test('the list holds only my applications and follows the list rules', function (): void {
    trackedApplication(['email' => 'someone@gmail.com']);
    $second = trackedApplication(['email' => 'ADA@gmail.com', 'status' => ApplicationStatus::Paid]);
    Sanctum::actingAs($this->student);

    expect($this->getJson('/api/v1/student/applications')->assertOk()->json('data.*.reference'))
        ->toEqualCanonicalizing([$this->application->reference, $second->reference])
        ->and($this->getJson('/api/v1/student/applications?filter[status]=paid')->json('data.*.reference'))->toBe([$second->reference])
        ->and($this->getJson("/api/v1/student/applications?q={$second->reference}&sort=-created_at")->json('data.*.reference'))->toBe([$second->reference]);

    $this->getJson('/api/v1/student/applications?sort=email')->assertUnprocessable();
    $this->getJson('/api/v1/student/applications?per_page=101')->assertUnprocessable();
});

/* ---- ownership ---- */

test('another student\'s application is a 404 on every route', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    Sanctum::actingAs(userWithRole('student', ['email' => 'eve@gmail.com']));

    foreach (trackerCalls() as [$method, $suffix]) {
        $this->json($method, mine($suffix), ['code' => 'X', 'cohort_id' => $this->cohort->id])->assertNotFound();
    }

    expect(ApplicationCode::query()->count())->toBe(0);
});

test('without an account every call needs the right email or token', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $body = ['code' => 'X', 'cohort_id' => $this->cohort->id];

    foreach (trackerCalls() as [$method, $suffix]) {
        $this->json($method, theirs($suffix), $body)->assertUnprocessable();
        $this->json($method, theirs($suffix), $body, ['X-Application-Token' => 'wrong-token-wrong-token'])->assertNotFound();
        $this->json($method, theirs($suffix), $body, ['X-Applicant-Email' => 'eve@gmail.com'])->assertNotFound();
    }

    $this->getJson(theirs(), proof())->assertOk();
    $this->getJson(theirs(), ['X-Applicant-Email' => 'ada@gmail.com'])->assertOk();
});

test('staff, guests and deactivated students cannot use the signed-in routes', function (): void {
    $this->getJson(mine())->assertUnauthorized();

    actingAsRole('admissions-officer');
    $this->getJson(mine())->assertForbidden();

    Sanctum::actingAs(User::factory()->create(['is_active' => false]));
    $this->getJson(mine())->assertForbidden();
});

test('every tracker route is throttled and every signed-in one declares a permission', function (): void {
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'applicant.applications.')) {
            expect($route->gatherMiddleware())->toContain('throttle:applicant-tracker');
        }
        if (str_starts_with((string) $route->getName(), 'student.applications.')) {
            expect(collect($route->gatherMiddleware())->filter(fn (string $m) => str_starts_with($m, 'can:student-')))->not->toBeEmpty();
        }
    }
});

/* ---- codes ---- */

test('applying a code saves it, shows the price, counts no use and is idempotent', function (): void {
    $code = PromoCode::factory()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10, 'max_redemptions' => 1]);

    $this->putJson(theirs('/code'), ['code' => 'ten'], proof())->assertOk()
        ->assertJsonPath('data.code', ['code' => 'TEN', 'valid' => true])
        ->assertJsonPath('data.discount_kobo', 1_500_000)
        ->assertJsonPath('data.amount_due_kobo', 13_500_000);
    $this->putJson(theirs('/code'), ['code' => 'TEN'], proof())->assertOk();

    expect($code->refresh()->redemptions_count)->toBe(0)
        ->and(ApplicationCode::query()->count())->toBe(1)
        ->and(auditCount('application.code_applied'))->toBe(1);

    // The payment counts the use, once.
    pay(extra: ['promo_code' => 'TEN']);
    $this->putJson(theirs('/code'), ['code' => 'TEN'], proof())->assertOk()->assertJsonPath('data.amount_due_kobo', 13_500_000);
    expect($code->refresh()->redemptions_count)->toBe(1);
});

test('a second code is refused until the first is removed', function (): void {
    PromoCode::factory()->create(['code' => 'ONE', 'type' => 'percent', 'value' => 10]);
    PromoCode::factory()->create(['code' => 'TWO', 'type' => 'percent', 'value' => 20]);

    $this->putJson(theirs('/code'), ['code' => 'ONE'], proof())->assertOk();
    $this->putJson(theirs('/code'), ['code' => 'TWO'], proof())->assertConflict();
    $this->deleteJson(theirs('/code'), [], proof())->assertOk()->assertJsonPath('data.code', null)->assertJsonPath('data.discount_kobo', 0);
    $this->deleteJson(theirs('/code'), [], proof())->assertOk();
    $this->putJson(theirs('/code'), ['code' => 'TWO'], proof())->assertOk()->assertJsonPath('data.discount_kobo', 3_000_000);

    expect(auditCount('application.code_removed'))->toBe(1);
});

test('invalid codes are refused', function (array $attributes): void {
    PromoCode::factory()->create(['code' => 'BAD', ...$attributes]);

    $this->putJson(theirs('/code'), ['code' => 'BAD'], proof())->assertUnprocessable()->assertJsonValidationErrors('code');
})->with([
    'inactive' => [['is_active' => false]],
    'expired' => [['expires_at' => '2020-01-01 00:00:00']],
    'used up' => [['max_redemptions' => 1, 'redemptions_count' => 1]],
]);

test('another student\'s scholarship code is refused and my own changes nothing', function (): void {
    $other = trackedApplication(['email' => 'eve@gmail.com']);
    $bound = ['kind' => PromoCode::KIND_SCHOLARSHIP, 'type' => 'percent', 'value' => 50];
    PromoCode::factory()->create([...$bound, 'code' => 'SCH-EVE', 'bound_email' => 'eve@gmail.com', 'application_id' => $other->id]);
    PromoCode::factory()->create([...$bound, 'code' => 'SCH-ADA', 'bound_email' => 'ada@gmail.com', 'application_id' => $this->application->id]);
    Sanctum::actingAs($this->student);

    $this->putJson(mine('/code'), ['code' => 'SCH-EVE'])->assertUnprocessable();
    $this->putJson(mine('/code'), ['code' => 'SCH-ADA'])->assertOk()->assertJsonPath('data.code', null);
});

test('a code cannot be changed after money is claimed', function (): void {
    PromoCode::factory()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10]);
    $this->putJson(theirs('/code'), ['code' => 'TEN'], proof())->assertOk();
    $payment = pay(extra: ['promo_code' => 'TEN']);
    $this->postJson("/api/v1/payments/{$payment->reference}/transfer-made")->assertOk();

    $this->deleteJson(theirs('/code'), [], proof())->assertConflict();
    $this->putJson(theirs('/code'), ['code' => 'TEN'], proof())->assertConflict();
});

/* ---- cohort ---- */

test('choosing a cohort offers only open cohorts with seats in the same programme', function (): void {
    $next = Cohort::factory()->create(['programme_id' => $this->programme->id]);
    $full = Cohort::factory()->create(['programme_id' => $this->programme->id, 'seats_total' => 1, 'seats_taken' => 1]);
    $draft = Cohort::factory()->create(['programme_id' => $this->programme->id, 'status' => CohortStatus::Draft]);
    $foreign = Cohort::factory()->create();

    expect($this->getJson(theirs('/cohorts'), proof())->assertOk()->json('data.*.id'))->toEqualCanonicalizing([$this->cohort->id, $next->id]);

    $this->putJson(theirs('/cohort'), ['cohort_id' => $full->id], proof())->assertConflict();
    $this->putJson(theirs('/cohort'), ['cohort_id' => $draft->id], proof())->assertConflict();
    $this->putJson(theirs('/cohort'), ['cohort_id' => $foreign->id], proof())->assertUnprocessable();
    $this->putJson(theirs('/cohort'), ['cohort_id' => $next->id], proof())->assertOk()->assertJsonPath('data.preferred_cohort.id', $next->id);
    $this->putJson(theirs('/cohort'), ['cohort_id' => $next->id], proof())->assertOk();

    expect(auditCount('application.cohort_chosen'))->toBe(1);
});

test('a live hold moves with the cohort and keeps its expiry', function (): void {
    $next = Cohort::factory()->create(['programme_id' => $this->programme->id]);
    pay();
    $expiry = SeatReservation::query()->where('status', SeatReservationStatus::Held)->sole()->expires_at;
    $this->travel(5)->minutes();

    $this->putJson(theirs('/cohort'), ['cohort_id' => $next->id], proof())->assertOk();

    $hold = SeatReservation::query()->where('status', SeatReservationStatus::Held)->sole();
    expect($hold->cohort_id)->toBe($next->id)
        ->and($hold->expires_at->equalTo($expiry))->toBeTrue()
        ->and($this->cohort->refresh()->seats_reserved)->toBe(0)
        ->and($next->refresh()->seats_reserved)->toBe(1);
});

test('a differently priced cohort waits for the open payment to end', function (): void {
    $dearer = Cohort::factory()->create(['programme_id' => $this->programme->id, 'fee_kobo' => 20_000_000]);
    pay();

    $this->putJson(theirs('/cohort'), ['cohort_id' => $dearer->id], proof())->assertConflict();
    $this->travel(31)->minutes();
    $this->putJson(theirs('/cohort'), ['cohort_id' => $dearer->id], proof())->assertOk()->assertJsonPath('data.amount_due_kobo', 20_000_000);

    expect($dearer->refresh()->seats_reserved)->toBe(0);
});

/* ---- holds ---- */

test('the scheduler releases an expired hold and renewing takes it again', function (): void {
    pay();
    $this->postJson(theirs('/renew-hold'), [], proof())->assertConflict();

    $this->travel(31)->minutes();
    $this->getJson(theirs(), proof())->assertJsonPath('data.hold.held', false)->assertJsonPath('data.hold.seconds_remaining', 0);
    $this->artisan('payments:expire-windows')->assertSuccessful();
    expect($this->cohort->refresh()->seats_reserved)->toBe(0);

    $this->getJson(theirs(), proof())->assertJsonPath('data.actions.can_renew_hold', true);
    $this->postJson(theirs('/renew-hold'), [], proof())->assertOk()->assertJsonPath('data.hold.held', true);

    // A second renewal finds the hold live: no second seat.
    $this->postJson(theirs('/renew-hold'), [], proof())->assertConflict();
    expect($this->cohort->refresh()->seats_reserved)->toBe(1)
        ->and(Payment::query()->sole()->status)->toBe(PaymentStatus::Pending)
        ->and(auditCount('application.hold_renewed'))->toBe(1);
});

test('renewing is refused when the cohort has no seat left, and nothing changes', function (): void {
    pay();
    $this->travel(31)->minutes();
    $this->artisan('payments:expire-windows')->assertSuccessful();
    $this->cohort->update(['seats_taken' => 5]);

    $this->postJson(theirs('/renew-hold'), [], proof())->assertConflict();

    expect(Payment::query()->sole()->status)->toBe(PaymentStatus::Expired)
        ->and($this->cohort->refresh()->seats_reserved)->toBe(0);
});

test('a hold that never had a payment can be renewed, once there was one', function (): void {
    $this->application->update(['status' => ApplicationStatus::AwaitingPayment]);
    $this->postJson(theirs('/renew-hold'), [], proof())->assertConflict();

    SeatReservation::query()->create([
        'cohort_id' => $this->cohort->id, 'application_id' => $this->application->id,
        'status' => SeatReservationStatus::Released, 'released_at' => now(),
    ]);

    $this->postJson(theirs('/renew-hold'), [], proof())->assertOk()->assertJsonPath('data.hold.held', true);
    expect($this->cohort->refresh()->seats_reserved)->toBe(1);
});

test('an expired online payment asks for a new payment', function (): void {
    pay('online');
    $this->travel(31)->minutes();
    $this->artisan('enrolments:expire-holds')->assertSuccessful();

    $this->postJson(theirs('/renew-hold'), [], proof())->assertConflict();
});
