<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Events\QuizPassed;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\LevelModule;
use App\Models\ModuleItem;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    seedRolesAndPermissions();

    $this->programme = Programme::factory()->create();
    $this->level = ProgrammeLevel::factory()->create(['programme_id' => $this->programme->id]);
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'start_date' => now()->subDays(2)->toDateString()]);
    $this->module = LevelModule::factory()->create(['programme_level_id' => $this->level->id, 'name' => 'Week 1', 'sort_order' => 1, 'is_published' => true]);

    $this->quiz = ModuleItem::factory()->quiz()->create(['level_module_id' => $this->module->id, 'title' => 'Basics quiz']);
    foreach (range(1, 3) as $n) {
        QuizQuestion::factory()->create(['module_item_id' => $this->quiz->id, 'sort_order' => $n, 'prompt' => "Question {$n}?", 'correct_index' => $n - 1]);
    }

    $this->student = userWithRole('student', ['email' => 'ada@gmail.com', 'name' => 'Ada Obi']);
    $this->enrolment = quizEnrolment($this->student, EnrolmentStatus::Active, $this->cohort);
    Sanctum::actingAs($this->student);
});

function quizEnrolment(User $user, EnrolmentStatus $status, Cohort $cohort): Enrolment
{
    $app = Application::factory()->create(['programme_id' => $cohort->programme_id, 'email' => $user->email, 'status' => ApplicationStatus::Enrolled]);

    return Enrolment::factory()->create([
        'application_id' => $app->id, 'programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id, 'user_id' => $user->id,
        'status' => $status, 'activated_at' => now()->subDay(),
    ]);
}

function quizStartUrl(?ModuleItem $quiz = null): string
{
    return '/api/v1/student/learn/items/'.($quiz ?? test()->quiz)->id.'/quiz/attempts';
}

function quizAttemptUrl(string $id, string $suffix = ''): string
{
    return "/api/v1/student/learn/quiz-attempts/{$id}{$suffix}";
}

/** Starts an attempt and returns the response data. */
function quizStartAttempt(?ModuleItem $quiz = null): array
{
    return test()->postJson(quizStartUrl($quiz))->assertSuccessful()->json('data');
}

/**
 * Answers the questions of an attempt: `$right` of them correctly (the position is read from the server-side snapshot,
 * which the learner never sees), the rest wrongly. Questions are answered in the order shown.
 */
function quizAnswerAttempt(string $attemptId, int $right, ?int $total = null): void
{
    $snapshot = QuizAttempt::query()->findOrFail($attemptId)->snapshot['questions'];

    foreach (array_slice($snapshot, 0, $total ?? count($snapshot)) as $index => $question) {
        $position = $index < $right ? $question['correct_position'] : ($question['correct_position'] + 1) % count($question['options']);
        test()->putJson(quizAttemptUrl($attemptId, "/answers/{$question['id']}"), ['option' => $position])->assertOk();
    }
}

/** Every string key anywhere in a response. */
function quizKeysOf(array $data): array
{
    $keys = [];
    $walk = function (array $node) use (&$keys, &$walk): void {
        foreach ($node as $key => $value) {
            if (is_string($key)) {
                $keys[] = $key;
            }

            if (is_array($value)) {
                $walk($value);
            }
        }
    };
    $walk($data);

    return $keys;
}

/* ---- starting ---- */

test('starting creates a server-timed attempt with a stored shuffled option order and no correct answers', function (): void {
    $this->travelTo(now()->startOfSecond());

    $response = $this->postJson(quizStartUrl())->assertCreated();
    $data = $response->json('data');

    expect($data['status'])->toBe('in_progress')
        ->and($data['number'])->toBe(1)
        ->and($data['question_count'])->toBe(3)
        ->and($data['questions'])->toHaveCount(3)
        ->and($data['seconds_left'])->toBe(1800)
        ->and($data['expires_at'])->toBe(now()->addMinutes(30)->toIso8601String());

    // Nothing that reveals the answer, in any key or in the text.
    expect(quizKeysOf($data))->not->toContain('correct', 'correct_index', 'correct_position', 'is_correct', 'explanation', 'snapshot');
    expect($response->getContent())->not->toContain('Because of the first rule')->not->toContain('snapshot');

    $attempt = QuizAttempt::query()->findOrFail($data['id']);
    expect($attempt->started_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and($attempt->pass_percent)->toBe(70);

    // The order the learner sees is the stored one, so a reload shows the same thing.
    foreach ($data['questions'] as $index => $question) {
        expect($question['options'])->toBe($attempt->snapshot['questions'][$index]['options'])
            ->and($question['selected'])->toBeNull();
    }
});

test('starting twice returns the same running attempt and audits one start', function (): void {
    $first = $this->postJson(quizStartUrl())->assertCreated()->json('data.id');
    $second = $this->postJson(quizStartUrl())->assertOk()->json('data.id');

    expect($second)->toBe($first)
        ->and(QuizAttempt::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'learn.quiz_started')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'learn.quiz_started')->first()->actor_id)->toBe($this->student->id);
});

test('the item detail describes the quiz and never lists questions', function (): void {
    $detail = $this->getJson('/api/v1/student/learn/items/'.$this->quiz->id)->assertOk()->json('data');

    expect($detail['quiz'])->toMatchArray([
        'question_count' => 3, 'time_limit_minutes' => 30, 'pass_percent' => 70, 'max_attempts' => 3, 'allow_review' => false,
        'attempts_used' => 0, 'attempts_left' => 3, 'passed' => false, 'can_start' => true, 'in_progress_attempt' => null,
    ])
        ->and(quizKeysOf($detail))->not->toContain('options', 'questions', 'correct_position', 'prompt');

    $id = quizStartAttempt()['id'];
    $detail = $this->getJson('/api/v1/student/learn/items/'.$this->quiz->id)->json('data.quiz');

    expect($detail['in_progress_attempt']['id'])->toBe($id)
        ->and($detail['attempts_used'])->toBe(1)
        ->and($detail['attempts'][0]['status'])->toBe('in_progress');
});

test('a non-quiz item cannot be started as a quiz, and an unpublished quiz or module is hidden', function (): void {
    $video = ModuleItem::factory()->create(['level_module_id' => $this->module->id]);
    $this->postJson(quizStartUrl($video))->assertNotFound();

    $this->quiz->update(['is_published' => false]);
    $this->postJson(quizStartUrl())->assertNotFound();
    $this->getJson('/api/v1/student/learn/items/'.$this->quiz->id)->assertNotFound();

    $this->quiz->update(['is_published' => true]);
    $this->module->update(['is_published' => false]);
    $this->postJson(quizStartUrl())->assertNotFound();
});

test('a quiz in a module that has not opened is locked', function (): void {
    $this->module->update(['unlock_week' => 4]);

    $this->postJson(quizStartUrl())->assertStatus(409)->assertJsonPath('code', 'ITEM_LOCKED');
    expect(QuizAttempt::query()->count())->toBe(0);
});

test('a quiz that is not ready cannot be started', function (): void {
    QuizQuestion::query()->delete();

    $this->postJson(quizStartUrl())->assertStatus(409);
    expect(QuizAttempt::query()->count())->toBe(0);
});

/* ---- answering and resuming ---- */

test('answers are saved at once and restored after leaving and coming back', function (): void {
    $attempt = quizStartAttempt();
    $questions = $attempt['questions'];

    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$questions[0]['id']}"), ['option' => 2])->assertOk()
        ->assertJsonPath('data.question_id', $questions[0]['id'])
        ->assertJsonPath('data.option', 2);
    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$questions[2]['id']}"), ['option' => 1])->assertOk();
    // Changing your mind replaces the earlier answer.
    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$questions[0]['id']}"), ['option' => 3])->assertOk();

    expect(QuizAttemptAnswer::query()->count())->toBe(2);

    $this->travel(10)->minutes();
    $resumed = $this->getJson(quizAttemptUrl($attempt['id']))->assertOk()->json('data');

    expect($resumed['answered_count'])->toBe(2)
        ->and(array_column($resumed['questions'], 'selected'))->toBe([3, null, 1])
        ->and(array_column($resumed['questions'], 'options'))->toBe(array_column($questions, 'options'))
        ->and($resumed['seconds_left'])->toBeLessThanOrEqual(1200)->toBeGreaterThan(1190)
        ->and(quizKeysOf($resumed))->not->toContain('correct', 'correct_position', 'is_correct', 'explanation');

    // Starting again resumes it too.
    $this->postJson(quizStartUrl())->assertOk()->assertJsonPath('data.id', $attempt['id']);

    // Autosave is not audited.
    expect(AuditLog::query()->where('action', 'like', 'learn.quiz%')->count())->toBe(1);
});

test('an answer after the deadline is rejected and not stored', function (): void {
    $attempt = quizStartAttempt();
    $question = $attempt['questions'][0]['id'];

    $this->travel(29)->minutes();
    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$question}"), ['option' => 1])->assertOk();

    // The deadline itself is already too late.
    $this->travelTo(QuizAttempt::query()->findOrFail($attempt['id'])->expires_at);
    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$question}"), ['option' => 2])
        ->assertStatus(409)->assertJsonPath('code', 'QUIZ_ATTEMPT_CLOSED');

    $this->travel(5)->minutes();
    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$attempt['questions'][1]['id']}"), ['option' => 0])
        ->assertStatus(409)->assertJsonPath('code', 'QUIZ_ATTEMPT_CLOSED');

    expect(QuizAttemptAnswer::query()->count())->toBe(1)
        ->and(QuizAttemptAnswer::query()->first()->position)->toBe(1);
});

test('tampered option positions and question ids are refused', function (): void {
    $attempt = quizStartAttempt();
    $question = $attempt['questions'][0]['id'];
    $url = quizAttemptUrl($attempt['id'], "/answers/{$question}");

    // The question has four options: positions 0 to 3.
    foreach ([-1, 4, 5, 99, 'a', 1.5, '1', true, null, [], [1]] as $bad) {
        $this->putJson($url, ['option' => $bad])->assertUnprocessable();
    }
    $this->putJson($url, [])->assertUnprocessable();
    $this->putJson($url, ['option' => 0, 'is_correct' => true])->assertOk();

    // A question that is not part of this attempt, or not an id at all.
    $this->putJson(quizAttemptUrl($attempt['id'], '/answers/'.fake()->uuid()), ['option' => 0])->assertNotFound();
    $this->putJson(quizAttemptUrl($attempt['id'], '/answers/not-a-uuid'), ['option' => 0])->assertNotFound();

    // A question of another quiz, even a real one.
    $other = QuizQuestion::factory()->create(['module_item_id' => ModuleItem::factory()->quiz()->create(['level_module_id' => $this->module->id])->id]);
    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$other->id}"), ['option' => 0])->assertNotFound();

    expect(QuizAttemptAnswer::query()->count())->toBe(1);
});

/* ---- submitting and grading ---- */

test('submitting grades on the server: score, percent and pass or fail against the pass mark', function (): void {
    Event::fake([QuizPassed::class]);

    // 2 of 3 right = 66.67%, below 70.
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 2);
    $result = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk()->json('data');

    expect($result['status'])->toBe('submitted')
        ->and($result['result'])->toMatchArray(['correct' => 2, 'total' => 3, 'percent' => 66.67, 'pass_percent' => 70, 'passed' => false, 'auto_submitted' => false])
        ->and($result['questions'])->toBeNull();
    Event::assertNotDispatched(QuizPassed::class);

    // 3 of 3 passes.
    $second = quizStartAttempt();
    expect($second['number'])->toBe(2);
    quizAnswerAttempt($second['id'], 3);
    $passed = $this->postJson(quizAttemptUrl($second['id'], '/submit'))->assertOk()->json('data.result');

    expect($passed)->toMatchArray(['correct' => 3, 'percent' => 100.0, 'passed' => true]);
    Event::assertDispatchedTimes(QuizPassed::class, 1);
});

test('the pass mark is exact: 2 of 3 passes a 66% mark and fails a 67% mark', function (): void {
    $this->quiz->update(['pass_percent' => 66]);
    $a = quizStartAttempt();
    quizAnswerAttempt($a['id'], 2);
    expect($this->postJson(quizAttemptUrl($a['id'], '/submit'))->json('data.result.passed'))->toBeTrue();

    QuizAttempt::query()->delete();
    $this->quiz->update(['pass_percent' => 67]);
    $b = quizStartAttempt();
    quizAnswerAttempt($b['id'], 2);
    expect($this->postJson(quizAttemptUrl($b['id'], '/submit'))->json('data.result.passed'))->toBeFalse();
});

test('unanswered questions are wrong', function (): void {
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 1, 1);

    $result = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk()->json('data.result');

    expect($result['correct'])->toBe(1)->and($result['percent'])->toBe(33.33);
});

test('submitting twice is idempotent: one grade, one audit record, one event', function (): void {
    Event::fake([QuizPassed::class]);
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 3);

    $first = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk()->json('data');
    $submittedAt = QuizAttempt::query()->findOrFail($attempt['id'])->submitted_at;
    $this->travel(5)->minutes();
    $second = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk()->json('data');

    expect($second['result'])->toBe($first['result'])
        ->and(QuizAttempt::query()->findOrFail($attempt['id'])->submitted_at->equalTo($submittedAt))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'learn.quiz_submitted')->count())->toBe(1);
    Event::assertDispatchedTimes(QuizPassed::class, 1);
});

test('nothing the client sends at submit time changes the grade', function (): void {
    $attempt = quizStartAttempt();

    $result = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'), [
        'score' => 100, 'percent' => 100, 'passed' => true, 'answers' => [], 'correct_count' => 3,
    ])->assertOk()->json('data.result');

    expect($result['correct'])->toBe(0)->and($result['passed'])->toBeFalse();
});

test('after submit no more answers are accepted', function (): void {
    $attempt = quizStartAttempt();
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();

    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$attempt['questions'][0]['id']}"), ['option' => 0])
        ->assertStatus(409)->assertJsonPath('code', 'QUIZ_ATTEMPT_CLOSED');
    expect(QuizAttemptAnswer::query()->count())->toBe(0);
});

test('a submit that arrives after the deadline grades only what was saved in time', function (): void {
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 1, 1);
    $this->travel(31)->minutes();

    // Before anything has graded it, the attempt reads as expired and shows no questions.
    $read = $this->getJson(quizAttemptUrl($attempt['id']))->assertOk()->json('data');
    expect($read['status'])->toBe('expired')->and($read['questions'])->toBeNull()->and($read['result'])->toBeNull();

    $result = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk()->json('data.result');
    expect($result['correct'])->toBe(1);
});

/* ---- review ---- */

test('correct answers are never in the result unless the quiz allows review', function (): void {
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 3);
    $response = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();

    expect($response->json('data.result.review'))->toBeNull()
        ->and($response->json('data.result.review_available'))->toBeFalse()
        ->and(quizKeysOf($response->json('data')))->not->toContain('correct_position', 'is_correct', 'explanation');
    expect($response->getContent())->not->toContain('Because of the first rule');
    expect($this->getJson(quizAttemptUrl($attempt['id']))->json('data.result.review'))->toBeNull();
});

test('with review on, answers are revealed once the learner has passed', function (): void {
    $this->quiz->update(['allow_review' => true]);
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 2);
    $failed = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk()->json('data.result');

    // Failed with attempts left: still no answers, so a retry is not a lookup.
    expect($failed['passed'])->toBeFalse()->and($failed['review_available'])->toBeFalse()->and($failed['review'])->toBeNull();

    $second = quizStartAttempt();
    quizAnswerAttempt($second['id'], 3);
    $passed = $this->postJson(quizAttemptUrl($second['id'], '/submit'))->assertOk()->json('data.result');

    expect($passed['review_available'])->toBeTrue()->and($passed['review'])->toHaveCount(3);

    foreach ($passed['review'] as $row) {
        expect($row)->toHaveKeys(['id', 'prompt', 'options', 'selected', 'correct', 'is_correct', 'explanation'])
            ->and($row['selected'])->toBe($row['correct'])->and($row['is_correct'])->toBeTrue();
    }

    // The earlier failed attempt now shows its review too (the learner has passed).
    $earlier = $this->getJson(quizAttemptUrl($attempt['id']))->json('data.result');
    expect($earlier['review_available'])->toBeTrue()
        ->and(collect($earlier['review'])->where('is_correct', false)->count())->toBe(1);
});

test('with review on, answers are revealed when attempts run out', function (): void {
    $this->quiz->update(['allow_review' => true, 'max_attempts' => 1]);
    $attempt = quizStartAttempt();
    $result = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk()->json('data.result');

    expect($result['attempts_left'])->toBe(0)->and($result['review_available'])->toBeTrue()->and($result['review'])->toHaveCount(3);
});

/* ---- attempt limits ---- */

test('attempts are limited per quiz, a pass ends them, and empty means unlimited', function (): void {
    $this->quiz->update(['max_attempts' => 2]);

    foreach ([1, 2] as $n) {
        $attempt = quizStartAttempt();
        expect($attempt['number'])->toBe($n);
        $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();
    }

    $this->postJson(quizStartUrl())->assertStatus(409)->assertJsonPath('code', 'QUIZ_NO_ATTEMPTS_LEFT');
    expect(QuizAttempt::query()->count())->toBe(2)
        ->and($this->getJson('/api/v1/student/learn/items/'.$this->quiz->id)->json('data.quiz.can_start'))->toBeFalse();

    // Unlimited.
    $this->quiz->update(['max_attempts' => null]);
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 3);
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();

    $this->postJson(quizStartUrl())->assertStatus(409)->assertJsonPath('code', 'QUIZ_ALREADY_PASSED');
});

test('the limit counts an attempt whose time ran out, and starting closes it first', function (): void {
    $this->quiz->update(['max_attempts' => 1]);
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 3);
    $this->travel(31)->minutes();

    // The scheduler has not run yet. Starting grades the old attempt (a pass) and then refuses a new one.
    $this->postJson(quizStartUrl())->assertStatus(409)->assertJsonPath('code', 'QUIZ_ALREADY_PASSED');

    $old = QuizAttempt::query()->findOrFail($attempt['id']);
    expect($old->status->value)->toBe('submitted')->and($old->auto_submitted)->toBeTrue()->and($old->passed)->toBeTrue();
});

/* ---- completion ---- */

test('passing marks the item complete, failing does not', function (): void {
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 1);
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();

    $outline = fn () => collect($this->getJson('/api/v1/student/learn/modules')->json('data.levels.0.modules.0.items'))->firstWhere('id', $this->quiz->id);
    expect($outline()['completed'])->toBeFalse()
        ->and($this->getJson('/api/v1/student/learn/modules')->json('data.completion.completed'))->toBe(0);

    $second = quizStartAttempt();
    quizAnswerAttempt($second['id'], 3);
    $this->postJson(quizAttemptUrl($second['id'], '/submit'))->assertOk();

    expect($outline()['completed'])->toBeTrue()
        ->and($this->getJson('/api/v1/student/learn/modules')->json('data.completion'))->toMatchArray(['completed' => 1, 'total' => 1, 'percent' => 100])
        ->and($this->getJson('/api/v1/student/learn/items/'.$this->quiz->id)->json('data.completed'))->toBeTrue();

    // The tick endpoint still refuses quizzes.
    $this->postJson('/api/v1/student/learn/items/'.$this->quiz->id.'/complete')->assertStatus(409);
});

test('the pass event carries what a points listener needs and fires once', function (): void {
    Event::fake([QuizPassed::class]);
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 3);
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();

    Event::assertDispatched(QuizPassed::class, fn (QuizPassed $event): bool => $event->enrolmentId === $this->enrolment->id
        && $event->itemId === $this->quiz->id && $event->attemptId === $attempt['id'] && $event->percent === 100.0);
    Event::assertDispatchedTimes(QuizPassed::class, 1);
});

/* ---- the dashboard ---- */

test('the dashboard lists quizzes to start and attempts running, and offers a quiz as the next item', function (): void {
    $dashboard = $this->getJson('/api/v1/student/dashboard')->assertOk();

    expect($dashboard->json('data.quizzes.available.0'))->toMatchArray(['id' => $this->quiz->id, 'title' => 'Basics quiz', 'attempts_left' => 3])
        ->and($dashboard->json('data.quizzes.in_progress'))->toBe([])
        ->and($dashboard->json('data.next_content_item.id'))->toBe($this->quiz->id);

    $attempt = quizStartAttempt();
    $dashboard = $this->getJson('/api/v1/student/dashboard')->assertOk();

    expect($dashboard->json('data.quizzes.available'))->toBe([])
        ->and($dashboard->json('data.quizzes.in_progress.0.attempt_id'))->toBe($attempt['id'])
        ->and(quizKeysOf($dashboard->json('data')))->not->toContain('correct_position', 'snapshot');

    quizAnswerAttempt($attempt['id'], 3);
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();
    $dashboard = $this->getJson('/api/v1/student/dashboard')->assertOk();

    expect($dashboard->json('data.quizzes'))->toBe(['available' => [], 'in_progress' => []])
        ->and($dashboard->json('data.completion_percent'))->toBe(100);
});

test('a quiz with no attempts left is not offered as the next item', function (): void {
    $this->quiz->update(['max_attempts' => 1]);
    $attempt = quizStartAttempt();
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();

    $dashboard = $this->getJson('/api/v1/student/dashboard')->assertOk();
    expect($dashboard->json('data.next_content_item'))->toBeNull()->and($dashboard->json('data.quizzes.available'))->toBe([]);
});

/* ---- expiry ---- */

test('the scheduled command grades attempts whose time ran out, once, from the saved answers', function (): void {
    Event::fake([QuizPassed::class]);
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 3);

    // Another learner's attempt, still running.
    $other = userWithRole('student', ['email' => 'bola@gmail.com']);
    quizEnrolment($other, EnrolmentStatus::Active, $this->cohort);
    $this->travel(10)->minutes();
    Sanctum::actingAs($other);
    $running = quizStartAttempt();

    $this->travel(21)->minutes();
    $this->artisan('quizzes:submit-expired')->assertSuccessful();

    $graded = QuizAttempt::query()->findOrFail($attempt['id']);
    expect($graded->status->value)->toBe('submitted')
        ->and($graded->auto_submitted)->toBeTrue()
        ->and($graded->passed)->toBeTrue()
        ->and((float) $graded->percent)->toBe(100.0)
        ->and(QuizAttempt::query()->findOrFail($running['id'])->status->value)->toBe('in_progress');

    $audit = AuditLog::query()->where('action', 'learn.quiz_auto_submitted')->get();
    expect($audit)->toHaveCount(1)->and($audit->first()->actor_id)->toBeNull();
    Event::assertDispatchedTimes(QuizPassed::class, 1);

    // Running it again changes nothing.
    $this->artisan('quizzes:submit-expired')->assertSuccessful();
    expect(AuditLog::query()->where('action', 'learn.quiz_auto_submitted')->count())->toBe(1);
    Event::assertDispatchedTimes(QuizPassed::class, 1);

    // The learner who was cut off sees the result when they come back.
    Sanctum::actingAs($this->student);
    $this->getJson(quizAttemptUrl($attempt['id']))->assertOk()
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.result.auto_submitted', true)
        ->assertJsonPath('data.result.passed', true);
});

test('the command is registered in the scheduler to run every minute', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'quizzes:submit-expired'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('* * * * *')->and($event->withoutOverlapping)->toBeTrue();
});

/* ---- the snapshot ---- */

test('editing or deleting a question mid-attempt does not change that attempt', function (): void {
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 3);

    // Staff change the correct answer and remove another question while the learner is working.
    QuizQuestion::query()->where('prompt', 'Question 1?')->update(['correct_index' => 3, 'options' => json_encode(['x', 'y', 'z', 'w'])]);
    QuizQuestion::query()->where('prompt', 'Question 2?')->delete();

    $result = $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk()->json('data.result');
    expect($result['correct'])->toBe(3)->and($result['total'])->toBe(3);

    // A new attempt sees the new quiz.
    $this->quiz->update(['max_attempts' => null]);
    QuizAttempt::query()->update(['passed' => false]);
    $new = quizStartAttempt();
    expect($new['question_count'])->toBe(2);
});

/* ---- ownership, access ---- */

test('another student cannot read, answer or submit my attempt, and the answer is the same as a missing one', function (): void {
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 1);
    $question = $attempt['questions'][0]['id'];

    $bola = userWithRole('student', ['email' => 'bola@gmail.com']);
    quizEnrolment($bola, EnrolmentStatus::Active, $this->cohort);
    Sanctum::actingAs($bola);

    $missing = fake()->uuid();
    foreach ([['GET', ''], ['PUT', "/answers/{$question}"], ['POST', '/submit']] as [$method, $suffix]) {
        $mine = $this->json($method, quizAttemptUrl($attempt['id'], $suffix), ['option' => 0]);
        $gone = $this->json($method, quizAttemptUrl($missing, $suffix), ['option' => 0]);

        $mine->assertNotFound();
        expect($mine->json())->toBe($gone->json());
    }

    // Nothing of mine changed, and Bola's own attempt is separate, numbered from 1, with its own clock.
    expect(QuizAttemptAnswer::query()->where('quiz_attempt_id', $attempt['id'])->count())->toBe(3)
        ->and(QuizAttempt::query()->findOrFail($attempt['id'])->status->value)->toBe('in_progress');

    $own = quizStartAttempt();
    expect($own['id'])->not->toBe($attempt['id'])->and($own['number'])->toBe(1);

    // Bola's item detail lists only Bola's attempts.
    $detail = $this->getJson('/api/v1/student/learn/items/'.$this->quiz->id)->json('data.quiz');
    expect($detail['attempts_used'])->toBe(1)->and($detail['attempts'][0]['id'])->toBe($own['id']);
});

test('a quiz of another programme or a withdrawn place is not reachable', function (): void {
    $otherProgramme = Programme::factory()->create();
    $otherLevel = ProgrammeLevel::factory()->create(['programme_id' => $otherProgramme->id]);
    $otherModule = LevelModule::factory()->create(['programme_level_id' => $otherLevel->id, 'is_published' => true]);
    $foreign = ModuleItem::factory()->quiz()->create(['level_module_id' => $otherModule->id]);
    QuizQuestion::factory()->create(['module_item_id' => $foreign->id]);

    $this->postJson(quizStartUrl($foreign))->assertNotFound();

    $this->enrolment->update(['status' => EnrolmentStatus::Withdrawn]);
    $this->postJson(quizStartUrl())->assertNotFound();
});

test('a completed enrolment can read its results but not start, answer or submit', function (): void {
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 1, 1);
    $this->enrolment->update(['status' => EnrolmentStatus::Completed]);

    $this->getJson(quizAttemptUrl($attempt['id']))->assertOk();
    $this->postJson(quizStartUrl())->assertForbidden();
    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$attempt['questions'][1]['id']}"), ['option' => 0])->assertForbidden();
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertForbidden();
    expect(QuizAttemptAnswer::query()->count())->toBe(1);
});

test('unpublishing a quiz mid-attempt stops answers; the scheduler still grades it', function (): void {
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 3);
    $this->quiz->update(['is_published' => false]);

    $this->getJson(quizAttemptUrl($attempt['id']))->assertNotFound();
    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$attempt['questions'][0]['id']}"), ['option' => 0])->assertNotFound();

    $this->travel(31)->minutes();
    $this->artisan('quizzes:submit-expired')->assertSuccessful();
    expect(QuizAttempt::query()->findOrFail($attempt['id'])->passed)->toBeTrue();
});

test('guests get 401, other roles 403, a deactivated student 403 and a pending password change blocks every route', function (): void {
    $attempt = quizStartAttempt();
    $question = $attempt['questions'][0]['id'];
    $routes = [
        ['POST', quizStartUrl()],
        ['GET', quizAttemptUrl($attempt['id'])],
        ['PUT', quizAttemptUrl($attempt['id'], "/answers/{$question}")],
        ['POST', quizAttemptUrl($attempt['id'], '/submit')],
    ];

    app('auth')->forgetGuards();
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url, ['option' => 0])->assertUnauthorized();
    }

    foreach (['instructor', 'admissions-officer'] as $role) {
        Sanctum::actingAs(userWithRole($role));

        foreach ($routes as [$method, $url]) {
            $this->json($method, $url, ['option' => 0])->assertForbidden();
        }
    }

    $this->student->forceFill(['must_change_password' => true])->save();
    Sanctum::actingAs($this->student);
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url, ['option' => 0])->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }

    $this->student->forceFill(['must_change_password' => false, 'is_active' => false])->save();
    Sanctum::actingAs($this->student);
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url, ['option' => 0])->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');
    }
});

test('the quiz permissions are separate: view alone cannot start or answer', function (): void {
    $attempt = quizStartAttempt();

    // The student role carries the permission, so take it off the role for this test.
    App\Models\Role::query()->where('name', 'student')->firstOrFail()->revokePermissionTo('student-quizzes.attempt');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Sanctum::actingAs(User::query()->findOrFail($this->student->id));

    $this->getJson(quizAttemptUrl($attempt['id']))->assertOk();
    $this->postJson(quizStartUrl())->assertForbidden();
    $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$attempt['questions'][0]['id']}"), ['option' => 0])->assertForbidden();
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertForbidden();
});

test('only the outcome is audited, never the answers', function (): void {
    $attempt = quizStartAttempt();
    quizAnswerAttempt($attempt['id'], 2);
    $this->postJson(quizAttemptUrl($attempt['id'], '/submit'))->assertOk();

    $logs = AuditLog::query()->where('action', 'like', 'learn.quiz%')->get();
    expect($logs->pluck('action')->sort()->values()->all())->toBe(['learn.quiz_started', 'learn.quiz_submitted']);

    foreach ($logs as $log) {
        $json = json_encode($log->metadata);
        expect($json)->not->toContain('position')->not->toContain('options')->not->toContain('Question 1');
    }
});

test('reading and answering run a fixed number of queries however many questions there are', function (): void {
    $count = function (int $extra): array {
        QuizAttempt::query()->delete();
        foreach (range(1, $extra) as $n) {
            QuizQuestion::factory()->create(['module_item_id' => $this->quiz->id, 'sort_order' => 10 + $n]);
        }

        $attempt = quizStartAttempt();
        $question = $attempt['questions'][0]['id'];

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(quizAttemptUrl($attempt['id']))->assertOk();
        $read = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->putJson(quizAttemptUrl($attempt['id'], "/answers/{$question}"), ['option' => 1])->assertOk();
        $answer = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$read, $answer];
    };

    $small = $count(0);
    $large = $count(10);

    expect($large)->toBe($small);
});
