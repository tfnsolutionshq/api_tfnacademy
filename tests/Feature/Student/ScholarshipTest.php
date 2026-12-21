<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\QuizAttemptStatus;
use App\Enums\ScholarshipDecision;
use App\Models\Application;
use App\Models\AptitudeAttempt;
use App\Models\AptitudeQuestion;
use App\Models\AuditLog;
use App\Models\Cohort;
use App\Models\Payment;
use App\Models\Programme;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

const APT_TOKEN = 'aptitude-token-aaaaaaaa-0001';
const APT_ADMIN = '/api/v1/admin';

beforeEach(function (): void {
    Notification::fake();
    seedRolesAndPermissions();
    $this->programme = Programme::factory()->create();
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'seats_total' => 5]);
    $this->student = userWithRole('student', ['email' => 'ada@gmail.com', 'name' => 'Ada Obi']);
    $this->scholarship = Scholarship::factory()->create(['percent' => 50, 'name' => 'Community Grant']);

    foreach (range(1, 4) as $n) {
        AptitudeQuestion::factory()->create(['sort_order' => $n, 'prompt' => "Question {$n}?", 'correct_index' => 0]);
    }

    $this->app1 = aptApp();
});

/**
 * @param  array<string, mixed>  $application
 * @param  array<string, mixed>  $detail
 */
function aptApp(ApplicationStatus $status = ApplicationStatus::Submitted, array $application = [], array $detail = [], ?Scholarship $scholarship = null): Application
{
    $app = Application::factory()->scholarship($scholarship ?? test()->scholarship)->create([
        'programme_id' => test()->programme->id,
        'cohort_id' => test()->cohort->id,
        'email' => 'ada@gmail.com',
        'status' => $status,
        'status_token_hash' => Application::hashStatusToken(APT_TOKEN),
        ...$application,
    ]);

    ScholarshipApplicationDetail::factory()->create(['application_id' => $app->id, ...$detail]);

    return $app->refresh();
}

/** An application the admin has already sent the test to. */
function aptSent(array $application = [], ?Scholarship $scholarship = null): Application
{
    return aptApp(ApplicationStatus::AssessmentPending, $application, ['test_link_sent_at' => now()], $scholarship);
}

function aptUrl(Application $app, string $suffix = ''): string
{
    return "/api/v1/applicant/applications/{$app->reference}/scholarship{$suffix}";
}

function aptOwn(Application $app, string $suffix = ''): string
{
    return "/api/v1/student/scholarship-applications/{$app->reference}{$suffix}";
}

/** @return array<string, string> */
function aptProof(): array
{
    return ['X-Application-Token' => APT_TOKEN];
}

function aptStart(Application $app): array
{
    return test()->postJson(aptUrl($app, '/test/attempts'), [], aptProof())->assertSuccessful()->json('data');
}

/** Answers `$right` of the questions correctly (positions come from the server-side snapshot) and the rest wrongly. */
function aptAnswer(Application $app, string $attemptId, int $right, ?int $total = null): void
{
    $snapshot = AptitudeAttempt::query()->findOrFail($attemptId)->snapshot['questions'];

    foreach (array_slice($snapshot, 0, $total ?? count($snapshot)) as $index => $question) {
        $position = $index < $right ? $question['correct_position'] : ($question['correct_position'] + 1) % count($question['options']);
        test()->putJson(aptUrl($app, "/test/attempts/{$attemptId}/answers/{$question['id']}"), ['option' => $position], aptProof())->assertOk();
    }
}

function aptSubmit(Application $app, string $attemptId): array
{
    return test()->postJson(aptUrl($app, "/test/attempts/{$attemptId}/submit"), [], aptProof())->assertOk()->json('data');
}

/** Plays the whole test as an applicant and returns the result block. */
function aptTake(Application $app, int $right): array
{
    $attempt = aptStart($app);
    aptAnswer($app, $attempt['id'], $right);

    return aptSubmit($app, $attempt['id']);
}

function aptSetting(string $key, int|string $value): void
{
    Setting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value, 'type' => 'integer', 'is_public' => false]);
}

function aptAudits(string $action): int
{
    return AuditLog::query()->where('action', $action)->count();
}

/* ============================================ my scholarship application ============================================ */

test('the status follows the application, the recorded score and the decision', function (ApplicationStatus $status, array $detail, string $expected): void {
    $app = aptApp($status, [], $detail);

    $this->getJson(aptUrl($app), aptProof())->assertOk()->assertJsonPath('data.status', $expected);
})->with([
    'new' => [ApplicationStatus::Submitted, [], 'under_review'],
    'under review' => [ApplicationStatus::UnderReview, [], 'under_review'],
    'test sent' => [ApplicationStatus::AssessmentPending, [], 'awaiting_test'],
    'passed' => [ApplicationStatus::Assessed, ['test_score' => 80, 'test_pass_mark' => 70], 'test_passed'],
    'exactly the pass mark' => [ApplicationStatus::Assessed, ['test_score' => 70, 'test_pass_mark' => 70], 'test_passed'],
    'failed' => [ApplicationStatus::Assessed, ['test_score' => 69, 'test_pass_mark' => 70], 'test_failed'],
    'awarded and awaiting payment' => [ApplicationStatus::AwaitingPayment, ['decision' => ScholarshipDecision::Awarded, 'test_score' => 80, 'test_pass_mark' => 70], 'awarded'],
    'awarded in full' => [ApplicationStatus::Enrolled, ['decision' => ScholarshipDecision::Awarded], 'awarded'],
    'declined' => [ApplicationStatus::Declined, ['decision' => ScholarshipDecision::Declined], 'declined'],
]);

test('a signed-in student sees the same view as the applicant link, and only their own applications', function (): void {
    $other = aptApp(application: ['email' => 'bola@gmail.com']);
    Sanctum::actingAs($this->student);

    $list = $this->getJson('/api/v1/student/scholarship-applications')->assertOk();
    expect(array_column($list->json('data'), 'reference'))->toBe([$this->app1->reference])
        ->and($list->getContent())->not->toContain($other->reference);

    $own = $this->getJson(aptOwn($this->app1))->assertOk()->json('data');
    expect($own)->toBe($this->getJson(aptUrl($this->app1), aptProof())->json('data'))
        ->and($own['scholarship'])->toBe(['name' => 'Community Grant', 'code' => $this->scholarship->code, 'percent' => 50])
        ->and($own['programme']['id'])->toBe($this->programme->id);
});

test('nothing private is ever shown: no circumstances, documents, notes, deciders or questions', function (): void {
    $app = aptApp(ApplicationStatus::AwaitingPayment, [], [
        'decision' => ScholarshipDecision::Awarded, 'decided_at' => now(), 'decided_by' => userWithRole('admissions-officer')->id,
        'decision_note' => 'Internal: strong case', 'financial_circumstances' => 'Secret hardship story', 'document_path' => 'docs/secret.pdf',
        'motivation' => 'My motivation text', 'awarded_percent' => 50, 'awarded_value_kobo' => 7_500_000,
    ]);

    $raw = $this->getJson(aptUrl($app), aptProof())->assertOk()->getContent();

    foreach (['Secret hardship', 'secret.pdf', 'Internal: strong case', 'My motivation', 'decided_by', 'decision_note', 'financial', 'document', 'correct_index', '"questions"'] as $leak) {
        expect($raw)->not->toContain($leak);
    }
});

test('the code and the money show only once awarded', function (): void {
    $app = aptApp(ApplicationStatus::Assessed, [], ['test_score' => 90, 'test_pass_mark' => 70]);
    // A code row exists for the application but the decision has not been made: it must stay hidden.
    PromoCode::query()->create([
        'code' => 'SCH-COMMUN-AAAA', 'kind' => 'scholarship', 'bound_email' => 'ada@gmail.com', 'application_id' => $app->id,
        'type' => 'percent', 'value' => 50, 'label' => 'x', 'max_redemptions' => 1, 'is_active' => true,
    ]);

    $before = $this->getJson(aptUrl($app), aptProof())->assertOk()->json('data');
    expect($before['code'])->toBeNull()->and($before['awarded'])->toBeFalse()
        ->and($before['coverage_percent'])->toBeNull()->and($before['coverage_kobo'])->toBeNull()
        ->and($before['amount_due_kobo'])->toBeNull()->and($before['amount_due'])->toBeNull()
        ->and($before['base_fee_kobo'])->toBe(15_000_000)
        ->and($this->getJson(aptUrl($app), aptProof())->getContent())->not->toContain('SCH-COMMUN-AAAA');

    $app->scholarshipDetail->update(['decision' => ScholarshipDecision::Awarded, 'awarded_percent' => 50, 'awarded_value_kobo' => 7_500_000]);

    $after = $this->getJson(aptUrl($app), aptProof())->assertOk()->json('data');
    expect($after['code'])->toBe('SCH-COMMUN-AAAA')->and($after['awarded'])->toBeTrue()
        ->and($after['coverage_percent'])->toBe(50)->and($after['coverage_kobo'])->toBe(7_500_000)
        ->and($after['amount_due_kobo'])->toBe(7_500_000)->and($after['amount_due'])->toBe('NGN 75,000');
});

test('the admin award flow still works after the applicant took the test, and the view matches the award', function (): void {
    $result = aptTake($this->app1 = aptSent(), 4);
    expect($result['result'])->toMatchArray(['score' => 100, 'passed' => true]);

    // Passing awards nothing by itself.
    $app = Application::query()->findOrFail($this->app1->id);
    expect($app->status)->toBe(ApplicationStatus::Assessed)->and($app->scholarshipDetail->decision)->toBe(ScholarshipDecision::Pending)
        ->and(PromoCode::query()->count())->toBe(0)->and(Payment::query()->count())->toBe(0);
    $this->getJson(aptUrl($app), aptProof())->assertJsonPath('data.status', 'test_passed')->assertJsonPath('data.code', null);

    actingAsRole('admissions-officer');
    $this->postJson(APT_ADMIN."/scholarship-applications/{$app->id}/award")->assertOk();

    $detail = $app->scholarshipDetail->refresh();
    $view = $this->getJson(aptUrl($app), aptProof())->assertOk()->json('data');
    $code = PromoCode::query()->where('application_id', $app->id)->firstOrFail();

    expect($view['status'])->toBe('awarded')->and($view['code'])->toBe($code->code)
        ->and($view['coverage_percent'])->toBe(50)->and($view['coverage_kobo'])->toBe($detail->awarded_value_kobo)
        ->and($view['amount_due_kobo'])->toBe(15_000_000 - $detail->awarded_value_kobo)
        ->and($app->refresh()->status)->toBe(ApplicationStatus::AwaitingPayment);
});

test('a full award follows the existing admin path: a zero payment, no code, nothing owed', function (): void {
    $app = aptSent(scholarship: Scholarship::factory()->create(['percent' => 100]));
    aptTake($app, 4);

    actingAsRole('admissions-officer');
    $this->postJson(APT_ADMIN."/scholarship-applications/{$app->id}/award")->assertOk();

    $view = $this->getJson(aptUrl($app), aptProof())->assertOk()->json('data');
    $payments = Payment::query()->where('application_id', $app->id)->get();

    expect($view['status'])->toBe('awarded')->and($view['code'])->toBeNull()
        ->and($view['coverage_percent'])->toBe(100)->and($view['amount_due_kobo'])->toBe(0)->and($view['amount_due'])->toBe('NGN 0')
        ->and($payments)->toHaveCount(1)->and($payments[0]->method)->toBe(PaymentMethod::ScholarshipFull)
        ->and(PromoCode::query()->count())->toBe(0);
});

test('a failed test cannot be awarded by the existing admin action', function (): void {
    $app = aptSent();
    $result = aptTake($app, 1);
    expect($result['result'])->toMatchArray(['score' => 25, 'passed' => false]);

    actingAsRole('admissions-officer');
    $this->postJson(APT_ADMIN."/scholarship-applications/{$app->id}/award")->assertStatus(409);
    $this->getJson(aptUrl($app), aptProof())->assertJsonPath('data.status', 'test_failed')->assertJsonPath('data.test.result.score', 25);
});

/* ====================================================== the test ===================================================== */

test('the test is not available until admin sends it', function (ApplicationStatus $status, array $detail): void {
    $app = aptApp($status, [], $detail);

    $view = $this->getJson(aptUrl($app), aptProof())->assertOk()->json('data.test');
    expect($view['available'])->toBeFalse()->and($view['can_start'])->toBeFalse();

    $this->postJson(aptUrl($app, '/test/attempts'), [], aptProof())->assertStatus(409)->assertJsonPath('code', 'TEST_NOT_AVAILABLE');
    expect(AptitudeAttempt::query()->count())->toBe(0);

    Sanctum::actingAs($this->student);
    $this->postJson(aptOwn($app, '/test/attempts'))->assertStatus(409)->assertJsonPath('code', 'TEST_NOT_AVAILABLE');
})->with([
    'new' => [ApplicationStatus::Submitted, []],
    'under review' => [ApplicationStatus::UnderReview, []],
    'already assessed' => [ApplicationStatus::Assessed, ['test_score' => 80, 'test_pass_mark' => 70]],
    'declined' => [ApplicationStatus::Declined, ['decision' => ScholarshipDecision::Declined]],
    'awarded' => [ApplicationStatus::AwaitingPayment, ['decision' => ScholarshipDecision::Awarded]],
]);

test('sending the test opens it, and admin cannot send a test that has no questions', function (): void {
    actingAsRole('admissions-officer');
    $app = $this->app1;

    AptitudeQuestion::query()->delete();
    $this->postJson(APT_ADMIN."/scholarship-applications/{$app->id}/send-test")->assertUnprocessable();
    expect($app->refresh()->status)->toBe(ApplicationStatus::Submitted);

    AptitudeQuestion::factory()->create();
    $this->postJson(APT_ADMIN."/scholarship-applications/{$app->id}/send-test")->assertOk();

    $test = $this->getJson(aptUrl($app), aptProof())->assertJsonPath('data.status', 'awaiting_test')->json('data.test');
    expect($test)->toMatchArray(['available' => true, 'can_start' => true, 'minutes' => 45, 'pass_mark' => 70, 'question_count' => 1, 'attempts_allowed' => 1, 'attempts_left' => 1, 'in_progress_attempt' => null]);
});

test('starting gives server-timed questions without answers, and starting again resumes the same attempt', function (): void {
    $this->freezeTime();
    $app = aptSent();

    $first = $this->postJson(aptUrl($app, '/test/attempts'), [], aptProof())->assertCreated()->json('data');
    expect($first['status'])->toBe('in_progress')->and($first['seconds_left'])->toBeBetween(45 * 60 - 1, 45 * 60)->and($first['question_count'])->toBe(4)
        ->and($first['pass_mark'])->toBe(70)->and($first['questions'])->toHaveCount(4)->and($first['result'])->toBeNull();

    foreach ($first['questions'] as $question) {
        expect(array_keys($question))->toBe(['id', 'prompt', 'options', 'selected']);
    }
    expect(json_encode($first))->not->toContain('correct')->not->toContain('explanation');

    $again = $this->postJson(aptUrl($app, '/test/attempts'), [], aptProof())->assertOk()->json('data');
    expect($again['id'])->toBe($first['id'])->and(AptitudeAttempt::query()->count())->toBe(1)
        ->and($this->getJson(aptUrl($app), aptProof())->json('data.test.in_progress_attempt'))->toBe($first['id'])
        ->and(aptAudits('scholarships.test_started'))->toBe(1);

    // The audit record names no actor for an applicant, and never carries a question or answer.
    expect(AuditLog::query()->where('action', 'scholarships.test_started')->value('actor_id'))->toBeNull();
});

test('a signed-in student takes the same test, with themselves as the audited actor', function (): void {
    $app = aptSent();
    Sanctum::actingAs($this->student);

    $attempt = $this->postJson(aptOwn($app, '/test/attempts'))->assertCreated()->json('data');
    foreach (AptitudeAttempt::query()->findOrFail($attempt['id'])->snapshot['questions'] as $question) {
        $this->putJson(aptOwn($app, "/test/attempts/{$attempt['id']}/answers/{$question['id']}"), ['option' => $question['correct_position']])->assertOk();
    }

    $this->getJson(aptOwn($app, "/test/attempts/{$attempt['id']}"))->assertOk()->assertJsonPath('data.answered_count', 4);
    $result = $this->postJson(aptOwn($app, "/test/attempts/{$attempt['id']}/submit"))->assertOk()->json('data.result');

    expect($result)->toMatchArray(['score' => 100, 'passed' => true])
        ->and(AuditLog::query()->where('action', 'scholarships.test_started')->value('actor_id'))->toBe($this->student->id)
        ->and(AuditLog::query()->where('action', 'scholarships.test_submitted')->value('actor_id'))->toBe($this->student->id)
        ->and($app->refresh()->status)->toBe(ApplicationStatus::Assessed);
});

test('a test with no questions cannot be started even if it was already sent', function (): void {
    $app = aptSent();
    AptitudeQuestion::query()->delete();

    $this->postJson(aptUrl($app, '/test/attempts'), [], aptProof())->assertStatus(409)->assertJsonPath('code', 'TEST_NOT_READY');
    $this->getJson(aptUrl($app), aptProof())->assertJsonPath('data.test.available', false);
});

test('answers are saved at once, restored after leaving, and checked against the shown options', function (): void {
    $app = aptSent();
    $attempt = aptStart($app);
    $question = $attempt['questions'][0];

    $saved = $this->putJson(aptUrl($app, "/test/attempts/{$attempt['id']}/answers/{$question['id']}"), ['option' => 2], aptProof())->assertOk()->json('data');
    expect($saved)->toMatchArray(['question_id' => $question['id'], 'option' => 2]);

    $this->putJson(aptUrl($app, "/test/attempts/{$attempt['id']}/answers/{$question['id']}"), ['option' => 1], aptProof())->assertOk();
    $restored = $this->getJson(aptUrl($app, "/test/attempts/{$attempt['id']}"), aptProof())->assertOk()->json('data');
    expect($restored['questions'][0]['selected'])->toBe(1)->and($restored['answered_count'])->toBe(1)
        ->and(DB::table('aptitude_attempt_answers')->count())->toBe(1);

    foreach ([4, 9, -1, '1', 1.5, null] as $bad) {
        $this->putJson(aptUrl($app, "/test/attempts/{$attempt['id']}/answers/{$question['id']}"), ['option' => $bad], aptProof())->assertUnprocessable();
    }
    $this->putJson(aptUrl($app, "/test/attempts/{$attempt['id']}/answers/".fake()->uuid()), ['option' => 0], aptProof())->assertNotFound();

    // Autosave is not audited and no answer is ever logged.
    expect(AuditLog::query()->where('action', 'like', 'scholarships.test%')->pluck('action')->all())->toBe(['scholarships.test_started']);
});

test('submitting grades on the server: the score is rounded down and compared with the pass mark exactly', function (): void {
    AptitudeQuestion::query()->where('sort_order', 4)->delete();   // 3 questions: 2 of 3 is 66.67%
    aptSetting('scholarships.test_pass_mark', 67);

    $failed = aptTake(aptSent(), 2);
    expect($failed['result'])->toMatchArray(['score' => 66, 'pass_mark' => 67, 'passed' => false]);

    aptSetting('scholarships.test_pass_mark', 66);
    $passed = aptTake($second = aptSent(), 2);
    expect($passed['result'])->toMatchArray(['score' => 66, 'pass_mark' => 66, 'passed' => true]);

    $detail = $second->scholarshipDetail->refresh();
    expect($detail->test_score)->toBe(66)->and($detail->test_pass_mark)->toBe(66)->and($detail->test_recorded_at)->not->toBeNull()
        ->and($second->refresh()->status)->toBe(ApplicationStatus::Assessed);
});

test('unanswered questions are wrong, and the result shows no per-question review', function (): void {
    $app = aptSent();
    $attempt = aptStart($app);
    aptAnswer($app, $attempt['id'], 2, 2);

    $result = aptSubmit($app, $attempt['id']);

    expect($result['result'])->toBe(['score' => 50, 'pass_mark' => 70, 'passed' => false, 'auto_submitted' => false])
        ->and($result['questions'])->toBeNull()
        ->and(json_encode($result))->not->toContain('correct')->not->toContain('review');
});

test('a double submission grades, records and audits once', function (): void {
    $app = aptSent();
    $attempt = aptStart($app);
    aptAnswer($app, $attempt['id'], 4);

    $first = aptSubmit($app, $attempt['id']);
    $submittedAt = AptitudeAttempt::query()->findOrFail($attempt['id'])->submitted_at;
    $this->travel(5)->minutes();
    $second = aptSubmit($app, $attempt['id']);
    $third = aptSubmit($app, $attempt['id']);

    expect($second['result'])->toBe($first['result'])->and($third['result'])->toBe($first['result'])->and($third['status'])->toBe('submitted')
        ->and(AptitudeAttempt::query()->findOrFail($attempt['id'])->submitted_at->equalTo($submittedAt))->toBeTrue()
        ->and(aptAudits('scholarships.test_submitted'))->toBe(1)
        ->and($app->scholarshipDetail->refresh()->test_score)->toBe(100);

    // Answers after the submit are refused.
    $question = AptitudeAttempt::query()->findOrFail($attempt['id'])->snapshot['questions'][0];
    $this->putJson(aptUrl($app, "/test/attempts/{$attempt['id']}/answers/{$question['id']}"), ['option' => 0], aptProof())->assertStatus(409)->assertJsonPath('code', 'TEST_ATTEMPT_CLOSED');
});

test('there is one attempt unless admin settings allow more', function (): void {
    $app = aptSent();
    aptTake($app, 1);

    // The one attempt settled the test, so it cannot be started again.
    $this->postJson(aptUrl($app, '/test/attempts'), [], aptProof())->assertStatus(409)->assertJsonPath('code', 'TEST_NOT_AVAILABLE');
    expect(AptitudeAttempt::query()->count())->toBe(1);
});

test('with more attempts, a failed try can be repeated, a pass is final, and the best score is recorded', function (): void {
    aptSetting('scholarships.test_attempts', 2);
    $app = aptSent();

    $first = aptTake($app, 2);
    expect($first['result'])->toMatchArray(['score' => 50, 'passed' => false]);

    // Not settled yet: still waiting for the test, the score is not recorded.
    $mid = $this->getJson(aptUrl($app), aptProof())->json('data');
    expect($mid['status'])->toBe('awaiting_test')->and($mid['test']['attempts_left'])->toBe(1)->and($mid['test']['can_start'])->toBeTrue()->and($mid['test']['result'])->toBeNull();

    $second = aptStart($app);
    expect($second['number'])->toBe(2);
    aptAnswer($app, $second['id'], 3);
    expect(aptSubmit($app, $second['id'])['result'])->toMatchArray(['score' => 75, 'passed' => true]);

    $done = $this->getJson(aptUrl($app), aptProof())->json('data');
    expect($done['status'])->toBe('test_passed')->and($done['test']['result']['score'])->toBe(75)->and($app->refresh()->status)->toBe(ApplicationStatus::Assessed);
    $this->postJson(aptUrl($app, '/test/attempts'), [], aptProof())->assertStatus(409);
});

test('with two attempts, failing both settles the test with the best score', function (): void {
    aptSetting('scholarships.test_attempts', 2);
    $app = aptSent();

    aptTake($app, 2);
    aptTake($app, 1);

    $view = $this->getJson(aptUrl($app), aptProof())->json('data');
    expect($view['status'])->toBe('test_failed')->and($view['test']['result'])->toMatchArray(['score' => 50, 'passed' => false])
        ->and($this->postJson(aptUrl($app, '/test/attempts'), [], aptProof())->status())->toBe(409);
});

test('time is enforced by the server: late answers are refused and a late submit grades only what was saved in time', function (): void {
    $app = aptSent();
    $attempt = aptStart($app);
    aptAnswer($app, $attempt['id'], 2, 2);

    $this->travelTo(AptitudeAttempt::query()->findOrFail($attempt['id'])->expires_at->subSecond());
    $questions = AptitudeAttempt::query()->findOrFail($attempt['id'])->snapshot['questions'];
    $this->putJson(aptUrl($app, "/test/attempts/{$attempt['id']}/answers/{$questions[2]['id']}"), ['option' => $questions[2]['correct_position']], aptProof())->assertOk();

    $this->travelTo(AptitudeAttempt::query()->findOrFail($attempt['id'])->expires_at);
    $this->putJson(aptUrl($app, "/test/attempts/{$attempt['id']}/answers/{$questions[3]['id']}"), ['option' => $questions[3]['correct_position']], aptProof())
        ->assertStatus(409)->assertJsonPath('code', 'TEST_ATTEMPT_CLOSED');

    $shown = $this->getJson(aptUrl($app, "/test/attempts/{$attempt['id']}"), aptProof())->assertOk()->json('data');
    expect($shown['status'])->toBe('expired')->and($shown['questions'])->toBeNull()->and($shown['seconds_left'])->toBe(0);

    // The applicant may still press submit: 3 saved in time, 1 late.
    $result = aptSubmit($app, $attempt['id']);
    expect($result['result'])->toMatchArray(['score' => 75, 'passed' => true]);
});

test('an abandoned attempt is graded by the scheduler, and running it twice changes nothing', function (): void {
    $app = aptSent();
    $attempt = aptStart($app);
    aptAnswer($app, $attempt['id'], 4);

    $this->artisan('scholarship-tests:submit-expired')->expectsOutputToContain('Graded 0')->assertSuccessful();
    expect(AptitudeAttempt::query()->findOrFail($attempt['id'])->status)->toBe(QuizAttemptStatus::InProgress);

    $this->travel(46)->minutes();
    $this->artisan('scholarship-tests:submit-expired')->expectsOutputToContain('Graded 1')->assertSuccessful();
    $this->artisan('scholarship-tests:submit-expired')->expectsOutputToContain('Graded 0')->assertSuccessful();

    $graded = AptitudeAttempt::query()->findOrFail($attempt['id']);
    expect($graded->auto_submitted)->toBeTrue()->and($graded->score)->toBe(100)
        ->and($app->refresh()->status)->toBe(ApplicationStatus::Assessed)->and($app->scholarshipDetail->refresh()->test_score)->toBe(100)
        ->and(aptAudits('scholarships.test_auto_submitted'))->toBe(1)
        ->and(AuditLog::query()->where('action', 'scholarships.test_auto_submitted')->value('actor_id'))->toBeNull();

    // A late submit after the scheduler is the same result, not a second grading.
    expect(aptSubmit($app, $attempt['id'])['result']['score'])->toBe(100)->and(aptAudits('scholarships.test_submitted'))->toBe(0);
});

test('starting after time ran out closes the old attempt first and then re-checks the rules', function (): void {
    $app = aptSent();
    $attempt = aptStart($app);
    aptAnswer($app, $attempt['id'], 1);

    $this->travel(50)->minutes();
    $this->postJson(aptUrl($app, '/test/attempts'), [], aptProof())->assertStatus(409)->assertJsonPath('code', 'TEST_NOT_AVAILABLE');

    // The closing was kept, not rolled back by the refusal.
    $closed = AptitudeAttempt::query()->findOrFail($attempt['id']);
    expect($closed->status)->toBe(QuizAttemptStatus::Submitted)->and($closed->auto_submitted)->toBeTrue()->and($closed->score)->toBe(25)
        ->and($app->refresh()->status)->toBe(ApplicationStatus::Assessed)->and(AptitudeAttempt::query()->count())->toBe(1);
});

test('what staff change while an attempt runs is respected', function (): void {
    $app = aptSent();
    $attempt = aptStart($app);
    $question = $attempt['questions'][0];

    // Editing a question does not change the running attempt: it is graded against what it was shown.
    actingAsRole('super-admin');
    AptitudeQuestion::query()->update(['correct_index' => 3]);
    $this->putJson(APT_ADMIN.'/scholarship-test', ['test_pass_mark' => 100])->assertOk();

    aptAnswer($app, $attempt['id'], 4);
    expect(aptSubmit($app, $attempt['id'])['result'])->toMatchArray(['score' => 100, 'pass_mark' => 70, 'passed' => true]);
    expect($question['id'])->not->toBeEmpty();

    // Staff decline another applicant mid-test: answers stop, and their decision stands after a submit.
    $declined = aptSent();
    $running = aptStart($declined);
    actingAsRole('admissions-officer');
    $this->postJson(APT_ADMIN."/scholarship-applications/{$declined->id}/decline")->assertOk();

    $first = AptitudeAttempt::query()->findOrFail($running['id'])->snapshot['questions'][0];
    $this->putJson(aptUrl($declined, "/test/attempts/{$running['id']}/answers/{$first['id']}"), ['option' => 0], aptProof())->assertStatus(409);
    aptSubmit($declined, $running['id']);
    expect($declined->refresh()->status)->toBe(ApplicationStatus::Declined)->and($declined->scholarshipDetail->refresh()->test_score)->toBeNull();

    // Staff record a score by hand mid-test: it stands too.
    $manual = aptSent();
    $open = aptStart($manual);
    actingAsRole('admissions-officer');
    $this->postJson(APT_ADMIN."/scholarship-applications/{$manual->id}/score", ['score' => 55])->assertOk();
    aptAnswer($manual, $open['id'], 0, 0);
    aptSubmit($manual, $open['id']);
    expect($manual->scholarshipDetail->refresh()->test_score)->toBe(55);
});

/* ================================================ ownership (IDOR) ================================================== */

test('another applicant cannot reach my application or my attempt, on any route', function (): void {
    $mine = aptSent();
    $attempt = aptStart($mine);
    $question = $attempt['questions'][0];

    $bolaToken = 'bola-token-bbbbbbbb-0002-xxxx';
    $bola = aptSent(['email' => 'bola@gmail.com', 'status_token_hash' => Application::hashStatusToken($bolaToken)]);
    $bolaProof = ['X-Application-Token' => $bolaToken];
    $bolaAttempt = $this->postJson(aptUrl($bola, '/test/attempts'), [], $bolaProof)->assertCreated()->json('data');

    $calls = [
        ['GET', aptUrl($mine)],
        ['POST', aptUrl($mine, '/test/attempts')],
        ['GET', aptUrl($mine, "/test/attempts/{$attempt['id']}")],
        ['PUT', aptUrl($mine, "/test/attempts/{$attempt['id']}/answers/{$question['id']}"), ['option' => 0]],
        ['POST', aptUrl($mine, "/test/attempts/{$attempt['id']}/submit")],
    ];

    // Bola's proof against my reference: the same 404 as a reference that does not exist.
    foreach ($calls as $call) {
        [$method, $url] = $call;
        $body = $call[2] ?? [];
        $theirs = $this->json($method, $url, $body, $bolaProof)->assertNotFound();
        $missing = $this->json($method, str_replace($mine->reference, 'SCH-00000', $url), $body, $bolaProof)->assertNotFound();
        expect($theirs->json())->toBe($missing->json());
    }
    $this->getJson(aptUrl($mine).'?email=bola@gmail.com')->assertNotFound();
    $this->getJson(aptUrl($mine), ['X-Applicant-Email' => 'bola@gmail.com'])->assertNotFound();

    // Bola's own proof with MY attempt id under HIS reference: 404, and my attempt is untouched.
    $this->getJson(aptUrl($bola, "/test/attempts/{$attempt['id']}"), $bolaProof)->assertNotFound();
    $this->putJson(aptUrl($bola, "/test/attempts/{$attempt['id']}/answers/{$question['id']}"), ['option' => 0], $bolaProof)->assertNotFound();
    $this->postJson(aptUrl($bola, "/test/attempts/{$attempt['id']}/submit"), [], $bolaProof)->assertNotFound();
    expect(AptitudeAttempt::query()->findOrFail($attempt['id'])->status)->toBe(QuizAttemptStatus::InProgress)
        ->and(AptitudeAttempt::query()->findOrFail($bolaAttempt['id'])->status)->toBe(QuizAttemptStatus::InProgress);
});

test('another signed-in student cannot reach my application or my attempt, and lists hold only mine', function (): void {
    $mine = aptSent();
    $attempt = aptStart($mine);
    $question = $attempt['questions'][0];
    $bola = userWithRole('student', ['email' => 'bola@gmail.com']);
    aptApp(ApplicationStatus::Submitted, ['email' => 'bola@gmail.com']);
    Sanctum::actingAs($bola);

    foreach ([
        ['GET', aptOwn($mine)],
        ['POST', aptOwn($mine, '/test/attempts')],
        ['GET', aptOwn($mine, "/test/attempts/{$attempt['id']}")],
        ['PUT', aptOwn($mine, "/test/attempts/{$attempt['id']}/answers/{$question['id']}"), ['option' => 0]],
        ['POST', aptOwn($mine, "/test/attempts/{$attempt['id']}/submit")],
    ] as $call) {
        $this->json($call[0], $call[1], $call[2] ?? [])->assertNotFound();
    }

    $list = $this->getJson('/api/v1/student/scholarship-applications')->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0]['reference'])->not->toBe($mine->reference);
});

test('an ordinary application is not a scholarship application, and proof is never optional', function (): void {
    $plain = Application::factory()->create(['programme_id' => $this->programme->id, 'email' => 'ada@gmail.com', 'status_token_hash' => Application::hashStatusToken(APT_TOKEN)]);

    $this->getJson("/api/v1/applicant/applications/{$plain->reference}/scholarship", aptProof())->assertNotFound();
    Sanctum::actingAs($this->student);
    $this->getJson("/api/v1/student/scholarship-applications/{$plain->reference}")->assertNotFound();

    // No proof at all, or the wrong one.
    $app = aptSent();
    $this->getJson(aptUrl($app))->assertUnprocessable();
    $this->postJson(aptUrl($app, '/test/attempts'))->assertUnprocessable();
    $this->getJson(aptUrl($app), ['X-Application-Token' => 'wrong-token-wrong-token-0000'])->assertNotFound();
    $this->getJson(aptUrl($app), ['X-Applicant-Email' => 'someone@else.com'])->assertNotFound();
    $this->getJson(aptUrl($app), ['X-Applicant-Email' => 'ADA@gmail.com'])->assertOk();
    expect(AptitudeAttempt::query()->count())->toBe(0);
});

/* ===================================================== access ======================================================= */

test('guests, staff and instructors cannot use the signed-in routes, and each route has its own permission', function (): void {
    $app = aptSent();
    $calls = [
        ['GET', '/api/v1/student/scholarship-applications'],
        ['GET', aptOwn($app)],
        ['POST', aptOwn($app, '/test/attempts')],
        ['GET', aptOwn($app, '/test/attempts/'.fake()->uuid())],
    ];

    app('auth')->forgetGuards();
    foreach ($calls as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    foreach (['admissions-officer', 'support', 'instructor'] as $role) {
        Sanctum::actingAs(userWithRole($role));
        foreach ($calls as [$method, $url]) {
            $this->json($method, $url)->assertForbidden();
        }
    }

    Sanctum::actingAs(User::factory()->create(['is_active' => false]));
    $this->getJson(aptOwn($app))->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');

    // Reading and taking the test are separate permissions.
    Role::query()->where('name', 'student')->firstOrFail()->revokePermissionTo('student-scholarships.take-test');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Sanctum::actingAs(User::query()->findOrFail($this->student->id));
    $this->getJson(aptOwn($app))->assertOk();
    $this->postJson(aptOwn($app, '/test/attempts'))->assertForbidden();

    Role::query()->where('name', 'student')->firstOrFail()->revokePermissionTo('student-scholarships.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Sanctum::actingAs(User::query()->findOrFail($this->student->id));
    $this->getJson(aptOwn($app))->assertForbidden();

    foreach (['student-scholarships.view', 'student-scholarships.take-test'] as $name) {
        foreach (['admin', 'admissions-officer', 'support', 'instructor'] as $role) {
            expect(Role::query()->where('name', $role)->firstOrFail()->hasPermissionTo($name))->toBeFalse();
        }
    }
});

test('every applicant scholarship route is throttled and every signed-in one declares a permission', function (): void {
    $seen = 0;

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();

        if (str_starts_with($name, 'applicant.scholarship.')) {
            $seen++;
            expect($route->gatherMiddleware())->toContain('throttle:applicant-test');
        }
        if (str_starts_with($name, 'student.scholarship-applications.')) {
            $seen++;
            expect($route->gatherMiddleware())->toContain('auth:sanctum', 'active', 'password.changed', 'can:student.access', 'throttle:student-api')
                ->and(collect($route->gatherMiddleware())->filter(fn (string $m) => str_starts_with($m, 'can:student-scholarships.')))->not->toBeEmpty();
        }
    }

    expect($seen)->toBe(11);
});

test('the applicant routes are limited per IP and per reference', function (): void {
    $app = aptApp();

    foreach (range(1, 60) as $i) {
        $this->getJson(aptUrl($app), aptProof())->assertOk();
    }

    $this->getJson(aptUrl($app), aptProof())->assertStatus(429);
});

test('my applications list searches, sorts, pages and refuses unlisted fields', function (): void {
    $second = aptApp(application: ['reference' => 'SCH-77777', 'submitted_at' => now()->addDay()]);
    Sanctum::actingAs($this->student);

    expect(array_column($this->getJson('/api/v1/student/scholarship-applications?q=77777')->json('data'), 'reference'))->toBe([$second->reference])
        ->and($this->getJson('/api/v1/student/scholarship-applications?per_page=1')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/student/scholarship-applications?sort=submitted_at')->assertOk()->json('data'))->toHaveCount(2)
        ->and($this->getJson('/api/v1/student/scholarship-applications?filter[programme_id]='.$this->programme->id)->json('data'))->toHaveCount(2)
        ->and($this->getJson('/api/v1/student/scholarship-applications?filter[programme_id]='.fake()->uuid())->json('data'))->toHaveCount(0);

    foreach (['filter[status]=awarded', 'filter[x]=1', 'sort=email', 'sort=-decision', 'per_page=0', 'per_page=101', 'page=0'] as $bad) {
        $this->getJson("/api/v1/student/scholarship-applications?{$bad}")->assertUnprocessable();
    }
});

test('the view makes a fixed number of queries however many attempts there are', function (): void {
    aptSetting('scholarships.test_attempts', 5);
    $app = aptSent();
    $count = function () use ($app): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(aptUrl($app), aptProof())->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $this->getJson(aptUrl($app), aptProof())->assertOk();
    $small = $count();

    foreach (range(1, 3) as $n) {
        AptitudeAttempt::query()->create([
            'application_id' => $app->id, 'number' => $n, 'status' => 'submitted', 'started_at' => now()->subHours(3), 'expires_at' => now()->subHours(2),
            'snapshot' => ['questions' => []], 'question_count' => 4, 'pass_mark' => 70, 'score' => 20, 'passed' => false,
        ]);
    }

    expect($count())->toBe($small);
});

/* =============================================== admin question authoring ============================================ */

test('staff write the test: add, edit, reorder and remove questions, all audited, with readiness reported', function (): void {
    AptitudeQuestion::query()->delete();
    actingAsRole('super-admin');

    $empty = $this->getJson(APT_ADMIN.'/scholarship-test/questions')->assertOk()->json('data');
    expect($empty)->toMatchArray(['ready' => false, 'minutes' => 45, 'pass_mark' => 70, 'attempts' => 1])->and($empty['problems'])->not->toBeEmpty();

    $created = $this->postJson(APT_ADMIN.'/scholarship-test/questions', ['prompt' => 'What is 2 + 2?', 'options' => ['3', '4', '5'], 'correct_index' => 1])->assertCreated()->json('data');
    expect($created['ready'])->toBeTrue()->and($created['problems'])->toBe([])->and($created['questions'][0])->toMatchArray(['prompt' => 'What is 2 + 2?', 'correct_index' => 1, 'sort_order' => 1]);

    $second = $this->postJson(APT_ADMIN.'/scholarship-test/questions', ['prompt' => 'Second?', 'options' => ['a', 'b'], 'correct_index' => 0])->assertCreated()->json('data.questions.1.id');
    $firstId = $created['questions'][0]['id'];

    $this->putJson(APT_ADMIN."/scholarship-test/questions/{$second}", ['prompt' => 'Second, reworded?', 'options' => ['a', 'b', 'c'], 'correct_index' => 2])->assertOk()
        ->assertJsonPath('data.questions.1.prompt', 'Second, reworded?');
    $this->putJson(APT_ADMIN.'/scholarship-test/questions/order', ['question_ids' => [$second, $firstId]])->assertOk()->assertJsonPath('data.questions.0.id', $second);
    $this->putJson(APT_ADMIN.'/scholarship-test/questions/order', ['question_ids' => [$second]])->assertUnprocessable();
    $this->deleteJson(APT_ADMIN."/scholarship-test/questions/{$second}")->assertNoContent();

    expect(AptitudeQuestion::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'like', 'scholarships.test_question%')->pluck('action')->sort()->values()->all())
        ->toBe(['scholarships.test_question_created', 'scholarships.test_question_created', 'scholarships.test_question_deleted', 'scholarships.test_question_updated', 'scholarships.test_questions_reordered']);
});

test('a question needs two to six different options and a valid correct answer', function (array $body): void {
    actingAsRole('super-admin');

    $this->postJson(APT_ADMIN.'/scholarship-test/questions', $body)->assertUnprocessable();
    expect(AptitudeQuestion::query()->count())->toBe(4);
})->with([
    'one option' => [['prompt' => 'Q?', 'options' => ['a'], 'correct_index' => 0]],
    'seven options' => [['prompt' => 'Q?', 'options' => ['a', 'b', 'c', 'd', 'e', 'f', 'g'], 'correct_index' => 0]],
    'duplicates' => [['prompt' => 'Q?', 'options' => ['a', 'A'], 'correct_index' => 0]],
    'blank option' => [['prompt' => 'Q?', 'options' => ['a', ' '], 'correct_index' => 0]],
    'correct out of range' => [['prompt' => 'Q?', 'options' => ['a', 'b'], 'correct_index' => 2]],
    'no prompt' => [['options' => ['a', 'b'], 'correct_index' => 0]],
    'string index' => [['prompt' => 'Q?', 'options' => ['a', 'b'], 'correct_index' => '1']],
]);

test('only staff with scholarship permissions can write the test, and applicants never see correct answers', function (): void {
    foreach (['instructor', 'student', 'finance-officer'] as $role) {
        actingAsRole($role);
        $this->getJson(APT_ADMIN.'/scholarship-test/questions')->assertForbidden();
        $this->postJson(APT_ADMIN.'/scholarship-test/questions', ['prompt' => 'Q?', 'options' => ['a', 'b'], 'correct_index' => 0])->assertForbidden();
    }

    // Applicant payloads never carry the stored correct index or any answer key.
    $app = aptSent();
    $attempt = aptStart($app);
    expect(json_encode($attempt))->not->toContain('correct_index')->not->toContain('correct_position');
});

test('the attempts setting is part of the aptitude test settings, bounded', function (): void {
    actingAsRole('super-admin');

    $this->putJson(APT_ADMIN.'/scholarship-test', ['test_attempts' => 3])->assertOk()->assertJsonPath('data.test_attempts', 3);
    expect($this->getJson(APT_ADMIN.'/scholarship-test/questions')->json('data.attempts'))->toBe(3);

    foreach ([0, 6, 'two', 1.5] as $bad) {
        $this->putJson(APT_ADMIN.'/scholarship-test', ['test_attempts' => $bad])->assertUnprocessable();
    }
});
