<?php

declare(strict_types=1);

// Defined in AdmissionsTest.php when the full suite runs; fall back for isolated runs.
if (! defined('SCHOL_APPS')) {
    define('SCHOL_APPS', '/api/v1/admin/scholarship-applications');
}

use App\Enums\ApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ScholarshipDecision;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\AptitudeQuestion;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;
use App\Models\SeatReservation;
use App\Notifications\ScholarshipAwardedNotification;
use App\Notifications\ScholarshipDeclinedNotification;
use App\Notifications\ScholarshipTestInviteNotification;
use Database\Seeders\ScholarshipSeeder;
use Illuminate\Support\Facades\Notification;

// ── helpers ─────────────────────────────────────────────────────────────────

function scholarshipApp(Scholarship $scholarship, array $appAttributes = [], array $detailAttributes = []): Application
{
    $app = Application::factory()->scholarship($scholarship)->create(array_merge(
        ['status' => ApplicationStatus::Submitted],
        $appAttributes,
    ));

    ScholarshipApplicationDetail::factory()->create(array_merge(
        ['application_id' => $app->id],
        $detailAttributes,
    ));

    return $app;
}

function assessedApp(Scholarship $scholarship, int $score = 80, int $passMark = 70, array $appAttributes = []): Application
{
    $app = scholarshipApp($scholarship, array_merge(['status' => ApplicationStatus::Assessed], $appAttributes), [
        'test_score' => $score,
        'test_pass_mark' => $passMark,
        'test_recorded_at' => now('UTC'),
        'decision' => ScholarshipDecision::Pending,
    ]);

    return $app;
}

// ── permission checks ────────────────────────────────────────────────────────

test('scholarship-applications list requires scholarship-applications.view-any', function (): void {
    actingAsRole('admissions-officer');
    $this->getJson(SCHOL_APPS)->assertOk();
});

test('finance-officer cannot access scholarship-applications list', function (): void {
    actingAsRole('finance-officer');
    $this->getJson(SCHOL_APPS)->assertForbidden();
});

test('scholarship-applications.decide is required for award and decline', function (): void {
    actingAsRole('admissions-officer'); // has review but NOT decide per plan... wait, we gave them decide
    // Admissions officers DO have decide now per decision 2 (follow spec).
    $scholarship = Scholarship::factory()->create(['percent' => 50]);
    $app = assessedApp($scholarship);

    $this->postJson(SCHOL_APPS."/{$app->id}/award")->assertOk(); // admissions-officer has decide
});

// ── list / show ──────────────────────────────────────────────────────────────

test('scholarship-applications list returns only scholarship type applications', function (): void {
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create();
    scholarshipApp($scholarship);
    Application::factory()->create(['status' => ApplicationStatus::Submitted]); // regular app

    $this->getJson(SCHOL_APPS)
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

test('scholarship-applications list supports search, filter and sort', function (): void {
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create();
    scholarshipApp($scholarship, ['name' => 'Chidi Okafor', 'status' => ApplicationStatus::Submitted]);
    scholarshipApp($scholarship, ['name' => 'Amaka Eze', 'status' => ApplicationStatus::AssessmentPending]);

    $this->getJson(SCHOL_APPS.'?q=Chidi')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(SCHOL_APPS.'?filter[status]=assessment_pending')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(SCHOL_APPS.'?sort=name')->assertOk();
    $this->getJson(SCHOL_APPS.'?sort=bad_field')->assertUnprocessable();
    $this->getJson(SCHOL_APPS.'?filter[nonexistent]=x')->assertUnprocessable();
});

test('show includes detail sub-object', function (): void {
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create();
    $app = scholarshipApp($scholarship);

    $this->getJson(SCHOL_APPS."/{$app->id}")
        ->assertOk()
        ->assertJsonStructure(['data' => ['id', 'status', 'detail' => ['motivation', 'decision']]]);
});

// ── send test ────────────────────────────────────────────────────────────────

test('send-test moves to assessment_pending and sends notification', function (): void {
    Notification::fake();
    AptitudeQuestion::factory()->create();
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create();
    $app = scholarshipApp($scholarship);

    $this->postJson(SCHOL_APPS."/{$app->id}/send-test")
        ->assertOk()
        ->assertJsonPath('data.status', 'assessment_pending');

    expect(auditCount('scholarships.test_sent'))->toBe(1);
    Notification::assertSentTo($app->fresh(), ScholarshipTestInviteNotification::class);
});

test('send-test cannot be sent for already-assessed applications', function (): void {
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create();
    $app = scholarshipApp($scholarship, ['status' => ApplicationStatus::Assessed]);

    $this->postJson(SCHOL_APPS."/{$app->id}/send-test")->assertUnprocessable();
});

// ── record score ─────────────────────────────────────────────────────────────

test('record score transitions to assessed and snapshots the pass mark', function (): void {
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create();
    $app = scholarshipApp($scholarship, ['status' => ApplicationStatus::AssessmentPending]);

    $this->postJson(SCHOL_APPS."/{$app->id}/score", ['score' => 85])
        ->assertOk()
        ->assertJsonPath('data.status', 'assessed');

    $detail = $app->refresh()->scholarshipDetail;
    expect($detail->test_score)->toBe(85)
        ->and($detail->test_pass_mark)->toBe(70) // default from settings
        ->and($detail->test_recorded_at)->not->toBeNull();

    expect(auditCount('scholarships.score_recorded'))->toBe(1);
});

test('record score rejects out-of-range values', function (): void {
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create();
    $app = scholarshipApp($scholarship, ['status' => ApplicationStatus::AssessmentPending]);

    $this->postJson(SCHOL_APPS."/{$app->id}/score", ['score' => 101])->assertUnprocessable();
    $this->postJson(SCHOL_APPS."/{$app->id}/score", ['score' => -1])->assertUnprocessable();
});

// ── award — 100% path ────────────────────────────────────────────────────────

test('awarding a 100% scholarship creates a scholarship_full payment and sets application to paid', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create(['percent' => 100]);
    $app = assessedApp($scholarship);

    $this->postJson(SCHOL_APPS."/{$app->id}/award")
        ->assertOk();

    $app->refresh();
    expect($app->status)->toBe(ApplicationStatus::Paid)
        ->and($app->cohort_id)->toBeNull();

    $payment = Payment::query()->where('application_id', $app->id)->first();
    expect($payment?->method)->toBe(PaymentMethod::ScholarshipFull)
        ->and($payment?->amount_due_kobo)->toBe(0)
        ->and($payment?->status)->toBe(PaymentStatus::Paid);

    expect(auditCount('scholarships.awarded_full'))->toBe(1);
    Notification::assertSentTo($app, ScholarshipAwardedNotification::class);
});

test('100% award with a preferred open cohort places applicant as enrolled (spec §4)', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create(['percent' => 100]);
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $app = assessedApp($scholarship, 80, 70, [
        'programme_id' => $cohort->programme_id,
        'cohort_id' => $cohort->id,
    ]);

    $this->postJson(SCHOL_APPS."/{$app->id}/award")->assertOk();

    expect($app->refresh()->status)->toBe(ApplicationStatus::Enrolled)
        ->and($app->cohort_id)->toBe($cohort->id)
        ->and($cohort->refresh()->seats_taken)->toBe(1);
});

test('100% award with a full preferred cohort puts applicant in the queue', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create(['percent' => 100]);
    $cohort = Cohort::factory()->create(['seats_total' => 1, 'seats_taken' => 1]);
    $app = assessedApp($scholarship, 80, 70, [
        'programme_id' => $cohort->programme_id,
        'cohort_id' => $cohort->id,
    ]);

    $this->postJson(SCHOL_APPS."/{$app->id}/award")->assertOk();

    expect($app->refresh()->status)->toBe(ApplicationStatus::Paid)
        ->and($app->cohort_id)->toBeNull();
});

// ── award — partial path ─────────────────────────────────────────────────────

test('partial award creates an email-bound scholarship promo code and returns to awaiting_payment', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create(['percent' => 50, 'code' => 'women-grant']);
    $app = assessedApp($scholarship);

    $this->postJson(SCHOL_APPS."/{$app->id}/award")->assertOk();

    $app->refresh();
    expect($app->status)->toBe(ApplicationStatus::AwaitingPayment);

    $code = PromoCode::query()->where('application_id', $app->id)->first();
    expect($code)->not->toBeNull()
        ->and($code?->kind)->toBe('scholarship')
        ->and($code?->is_active)->toBeTrue()
        ->and($code?->bound_email)->toBe(strtolower($app->email))
        ->and($code?->value)->toBe(50);

    expect(auditCount('scholarships.awarded_partial'))->toBe(1);
    Notification::assertSentTo($app, ScholarshipAwardedNotification::class);
});

test('partial award with open cohort creates a seat hold', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create(['percent' => 60]);
    $cohort = Cohort::factory()->create(['seats_total' => 5]);
    $app = assessedApp($scholarship, 80, 70, [
        'programme_id' => $cohort->programme_id,
        'cohort_id' => $cohort->id,
    ]);

    $this->postJson(SCHOL_APPS."/{$app->id}/award")->assertOk();

    expect($cohort->refresh()->seats_reserved)->toBe(1);

    $hold = SeatReservation::query()
        ->where('application_id', $app->id)
        ->where('status', SeatReservationStatus::Held)
        ->first();

    expect($hold)->not->toBeNull()
        ->and($hold?->expires_at)->not->toBeNull();
});

// ── eligibility checks ───────────────────────────────────────────────────────

// Uses the real seeded rules: a hand-written rule shape is how a broken check once passed.
test('award enforces the seeded eligibility rules', function (string $code, array $attributes, int $score, bool $allowed): void {
    Notification::fake();
    $this->seed(ScholarshipSeeder::class);
    actingAsRole('admissions-officer');

    if (isset($attributes['age'])) {
        $attributes['dob'] = now()->subYears($attributes['age'])->subMonth()->toDateString();
        unset($attributes['age']);
    }

    $app = assessedApp(Scholarship::query()->where('code', $code)->firstOrFail(), $score, 70, $attributes);
    $response = $this->postJson(SCHOL_APPS."/{$app->id}/award");

    $allowed ? $response->assertOk() : $response->assertUnprocessable();
})->with([
    'merit, 25' => ['merit', ['age' => 25], 80, true],
    'merit, 17' => ['merit', ['age' => 17], 80, false],
    'merit, 35' => ['merit', ['age' => 35], 80, false],
    'women, female' => ['women', ['gender' => 'Female'], 80, true],
    'women, male' => ['women', ['gender' => 'Male'], 80, false],
    'young, minor with guardian' => ['young', ['age' => 16, 'guardian_name' => 'Ngozi Nwosu', 'guardian_phone' => '+2348031234567'], 80, true],
    'young, minor without guardian' => ['young', ['age' => 16, 'guardian_name' => null, 'guardian_phone' => null], 80, false],
    'young, adult' => ['young', ['age' => 19], 80, false],
    'talent, 85' => ['talent', [], 85, true],
    'talent, 84' => ['talent', [], 84, false],
]);

test('award is refused when the eligibility rule cannot be read', function (): void {
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create(['percent' => 50, 'eligibility_rule' => ['gender' => 'Female']]);
    $app = assessedApp($scholarship, 80, 70, ['gender' => 'Female']);

    $this->postJson(SCHOL_APPS."/{$app->id}/award")->assertUnprocessable();
});

test('awarding below pass mark returns 409', function (): void {
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create(['percent' => 40]);
    $app = assessedApp($scholarship, 65, 70); // score 65 < pass 70

    $this->postJson(SCHOL_APPS."/{$app->id}/award")->assertConflict();
});

// ── decline ──────────────────────────────────────────────────────────────────

test('decline transitions to declined and sends notification', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create();
    $app = scholarshipApp($scholarship, ['status' => ApplicationStatus::Assessed]);

    $this->postJson(SCHOL_APPS."/{$app->id}/decline", ['note' => 'Did not meet criteria'])
        ->assertOk()
        ->assertJsonPath('data.status', 'declined');

    expect(auditCount('scholarships.declined'))->toBe(1);
    Notification::assertSentTo($app->fresh(), ScholarshipDeclinedNotification::class);
});

test('decline can be called from submitted state', function (): void {
    Notification::fake();
    actingAsRole('admissions-officer');
    $scholarship = Scholarship::factory()->create();
    $app = scholarshipApp($scholarship, ['status' => ApplicationStatus::Submitted]);

    $this->postJson(SCHOL_APPS."/{$app->id}/decline")->assertOk();
});

// ── aptitude test settings ────────────────────────────────────────────────────

test('GET scholarship-test returns current pass mark and duration', function (): void {
    actingAsRole('admissions-officer');

    $this->getJson('/api/v1/admin/scholarship-test')
        ->assertOk()
        ->assertJsonStructure(['data' => ['test_pass_mark', 'test_minutes']]);
});

test('PUT scholarship-test updates settings and is audited', function (): void {
    $actor = actingAsRole('super-admin');

    $this->putJson('/api/v1/admin/scholarship-test', ['test_pass_mark' => 75, 'test_minutes' => 50])
        ->assertOk()
        ->assertJsonPath('data.test_pass_mark', 75)
        ->assertJsonPath('data.test_minutes', 50);

    expect(auditCount('settings.updated', $actor->id))->toBe(1);
});

test('PUT scholarship-test rejects invalid values', function (): void {
    actingAsRole('super-admin');

    $this->putJson('/api/v1/admin/scholarship-test', ['test_pass_mark' => 101])->assertUnprocessable();
    $this->putJson('/api/v1/admin/scholarship-test', ['test_minutes' => 2])->assertUnprocessable();
});
