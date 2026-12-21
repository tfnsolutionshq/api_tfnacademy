<?php

declare(strict_types=1);

use App\Actions\Admin\Certificates\CertificateEligibility;
use App\Actions\Admin\Learning\GradeSubmission;
use App\Actions\Student\Points\AwardPoints;
use App\Actions\Student\Quiz\SubmitQuizAttempt;
use App\Enums\ApplicationStatus;
use App\Enums\CertificateStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\PointSource;
use App\Enums\SettingType;
use App\Events\QuizPassed;
use App\Jobs\Admin\GenerateCertificatePdf;
use App\Models\Application;
use App\Models\AssignmentSubmission;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\ClassroomLike;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\LevelModule;
use App\Models\ModuleItem;
use App\Models\PointAward;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\Role;
use App\Models\SessionAttendance;
use App\Models\Setting;
use App\Models\StudentProfile;
use App\Models\StudentStreak;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

const ENG = '/api/v1/student';

beforeEach(function (): void {
    seedRolesAndPermissions();
    Storage::fake('local');
    // 12:00 UTC on 10 March 2026 is 13:00 in Lagos.
    $this->travelTo(Carbon::parse('2026-03-10 12:00:00', 'UTC'));

    $this->programme = Programme::factory()->create(['name' => 'Web Development']);
    $this->level = ProgrammeLevel::factory()->create(['programme_id' => $this->programme->id]);
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'name' => 'Cohort A', 'start_date' => now()->subDays(2)->toDateString()]);
    $this->otherCohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'name' => 'Cohort B', 'start_date' => now()->subDays(2)->toDateString()]);
    $this->module = LevelModule::factory()->create(['programme_level_id' => $this->level->id, 'name' => 'Week 1', 'sort_order' => 1, 'is_published' => true]);

    $this->video = ModuleItem::factory()->create(['level_module_id' => $this->module->id, 'sort_order' => 1, 'title' => 'Intro video']);
    $this->doc = ModuleItem::factory()->document()->create(['level_module_id' => $this->module->id, 'sort_order' => 2, 'title' => 'Notes']);
    $this->assignment = ModuleItem::factory()->assignment(50)->create(['level_module_id' => $this->module->id, 'sort_order' => 3, 'title' => 'Build a page']);
    $this->quiz = ModuleItem::factory()->quiz()->create(['level_module_id' => $this->module->id, 'sort_order' => 4, 'title' => 'Basics quiz']);
    foreach (range(1, 3) as $n) {
        QuizQuestion::factory()->create(['module_item_id' => $this->quiz->id, 'sort_order' => $n, 'prompt' => "Question {$n}?", 'correct_index' => $n - 1]);
    }

    $this->ada = userWithRole('student', ['email' => 'ada@gmail.com', 'name' => 'Ada Obi']);
    $this->adaEnrolment = engEnrolment($this->ada, $this->cohort);
    Sanctum::actingAs($this->ada);
});

function engEnrolment(User $user, Cohort $cohort, EnrolmentStatus $status = EnrolmentStatus::Active): Enrolment
{
    $app = Application::factory()->create(['programme_id' => $cohort->programme_id, 'email' => $user->email, 'status' => ApplicationStatus::Enrolled]);

    return Enrolment::factory()->create([
        'application_id' => $app->id, 'programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id, 'user_id' => $user->id,
        'status' => $status, 'activated_at' => now()->subDay(),
    ]);
}

function engAward(Enrolment $enrolment, int $points, ?string $at = null): PointAward
{
    return PointAward::query()->create([
        'enrolment_id' => $enrolment->id, 'source_type' => PointSource::ItemCompleted, 'source_id' => fake()->uuid(),
        'points' => $points, 'awarded_at' => $at !== null ? Carbon::parse($at, 'UTC') : now(),
    ]);
}

/** @return array{0: User, 1: Enrolment} */
function engLearner(string $name, ?Cohort $cohort = null, ?int $points = null, ?string $at = null): array
{
    $cohort ??= test()->cohort;
    $user = userWithRole('student', ['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@example.com']);
    $enrolment = engEnrolment($user, $cohort);

    if ($points !== null) {
        engAward($enrolment, $points, $at);
    }

    return [$user, $enrolment];
}

function engComplete(ModuleItem $item): void
{
    test()->postJson(ENG."/learn/items/{$item->id}/complete")->assertSuccessful();
}

function engPoints(?Enrolment $enrolment = null): int
{
    return (int) PointAward::query()->where('enrolment_id', ($enrolment ?? test()->adaEnrolment)->id)->sum('points');
}

function engStreak(?User $user = null): ?StudentStreak
{
    return StudentStreak::query()->where('user_id', ($user ?? test()->ada)->id)->first();
}

/** Starts the quiz and answers `$right` of the 3 questions correctly; returns the attempt id. */
function engQuizAttempt(int $right): string
{
    $attempt = test()->postJson(ENG.'/learn/items/'.test()->quiz->id.'/quiz/attempts')->assertSuccessful()->json('data');

    foreach (array_slice(QuizAttempt::query()->findOrFail($attempt['id'])->snapshot['questions'], 0, 3) as $index => $question) {
        $position = $index < $right ? $question['correct_position'] : ($question['correct_position'] + 1) % count($question['options']);
        test()->putJson(ENG."/learn/quiz-attempts/{$attempt['id']}/answers/{$question['id']}", ['option' => $position])->assertOk();
    }

    return $attempt['id'];
}

function engSubmitQuiz(string $attemptId): void
{
    test()->postJson(ENG."/learn/quiz-attempts/{$attemptId}/submit")->assertOk();
}

function engWithoutPermission(User $user, string $permission): void
{
    Role::query()->where('name', 'student')->firstOrFail()->revokePermissionTo($permission);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Sanctum::actingAs(User::query()->findOrFail($user->id));
}

/* ====================================================== points ====================================================== */

test('finishing a video or document pays once, and repeating it pays nothing more', function (): void {
    engComplete($this->video);
    expect(engPoints())->toBe(10);

    engComplete($this->video);
    engComplete($this->video);
    expect(engPoints())->toBe(10)->and(PointAward::query()->count())->toBe(1);

    engComplete($this->doc);
    expect(engPoints())->toBe(20)->and(PointAward::query()->count())->toBe(2);

    $this->getJson(ENG.'/progress')->assertOk()->assertJsonPath('data.points.total', 20);
    $this->getJson(ENG.'/dashboard')->assertOk()->assertJsonPath('data.points.total', 20);
});

test('a graded assignment pays once; submitting, editing and re-grading pay nothing more', function (): void {
    $this->putJson(ENG."/learn/items/{$this->assignment->id}/submission", ['notes' => 'v1'])->assertCreated();
    $this->putJson(ENG."/learn/items/{$this->assignment->id}/submission", ['notes' => 'v2'])->assertOk();
    expect(engPoints())->toBe(0);

    $staff = userWithRole('admissions-officer');
    $submission = AssignmentSubmission::query()->firstOrFail();
    app(GradeSubmission::class)->handle($staff, $submission, 40, 'Good');
    expect(engPoints())->toBe(20);

    app(GradeSubmission::class)->handle($staff, $submission->refresh(), 10, 'Re-marked');
    app(GradeSubmission::class)->handle($staff, $submission->refresh(), 50, 'Again');
    expect(engPoints())->toBe(20)->and(PointAward::query()->where('source_type', 'assignment_graded')->count())->toBe(1);
});

test('a passed quiz pays once; a failed attempt pays nothing, and the pass event itself is idempotent', function (): void {
    $this->quiz->update(['max_attempts' => 3]);

    engSubmitQuiz(engQuizAttempt(1));
    expect(engPoints())->toBe(0);

    $passed = engQuizAttempt(3);
    engSubmitQuiz($passed);
    expect(engPoints())->toBe(30);

    // The same event again (a retried listener, a replayed job) cannot pay twice.
    QuizPassed::dispatch($this->adaEnrolment->id, $this->quiz->id, $passed, 100.0);
    QuizPassed::dispatch($this->adaEnrolment->id, $this->quiz->id, $passed, 100.0);
    engSubmitQuiz($passed);
    expect(engPoints())->toBe(30)->and(PointAward::query()->where('source_type', 'quiz_passed')->count())->toBe(1);
});

test('the same event cannot be paid twice, even when the unique key has to settle it', function (): void {
    $award = app(AwardPoints::class);
    $source = fake()->uuid();

    expect($award->handle($this->adaEnrolment->id, PointSource::ItemCompleted, $source))->toBeInstanceOf(PointAward::class)
        ->and($award->handle($this->adaEnrolment->id, PointSource::ItemCompleted, $source))->toBeNull()
        ->and(engPoints())->toBe(10);

    // The same id from a different kind of source is a different event.
    expect($award->handle($this->adaEnrolment->id, PointSource::QuizPassed, $source))->toBeInstanceOf(PointAward::class)
        ->and(engPoints())->toBe(40);

    // An award that already exists in the ledger (as if another request had just written it) is refused quietly.
    PointAward::query()->create(['enrolment_id' => $this->adaEnrolment->id, 'source_type' => PointSource::AssignmentGraded, 'source_id' => $source, 'points' => 20, 'awarded_at' => now()]);
    expect($award->handle($this->adaEnrolment->id, PointSource::AssignmentGraded, $source))->toBeNull();

    expect(fn () => PointAward::query()->create(['enrolment_id' => $this->adaEnrolment->id, 'source_type' => PointSource::AssignmentGraded, 'source_id' => $source, 'points' => 20, 'awarded_at' => now()]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('nothing is paid for a withdrawn place, an unknown place, or a source worth zero', function (): void {
    $award = app(AwardPoints::class);

    $this->adaEnrolment->update(['status' => EnrolmentStatus::Withdrawn]);
    expect($award->handle($this->adaEnrolment->id, PointSource::ItemCompleted, fake()->uuid()))->toBeNull();

    $this->adaEnrolment->update(['status' => EnrolmentStatus::Active]);
    expect($award->handle(fake()->uuid(), PointSource::ItemCompleted, fake()->uuid()))->toBeNull();

    Setting::query()->create(['key' => 'points.item_completed', 'value' => '0', 'type' => SettingType::Integer, 'is_public' => false]);
    expect($award->handle($this->adaEnrolment->id, PointSource::ItemCompleted, fake()->uuid()))->toBeNull()
        ->and(PointAward::query()->count())->toBe(0);
});

test('point values are editable settings, validated, and a change applies to later awards only', function (): void {
    engComplete($this->video);
    expect(engPoints())->toBe(10);

    actingAsRole('super-admin');
    $settings = $this->getJson('/api/v1/admin/settings')->assertOk();
    expect($settings->json('data.points'))->toBe(['item_completed' => 10, 'assignment_graded' => 20, 'quiz_passed' => 30]);

    foreach ([-1, 1001, 'ten', null, 2.5] as $bad) {
        $this->putJson('/api/v1/admin/settings', ['points' => ['item_completed' => $bad]])->assertUnprocessable();
    }

    $this->putJson('/api/v1/admin/settings', ['points' => ['item_completed' => 15]])->assertOk();

    Sanctum::actingAs($this->ada);
    engComplete($this->doc);
    expect(engPoints())->toBe(25)->and(PointAward::query()->orderBy('points')->pluck('points')->all())->toBe([10, 15]);

    // A learner cannot change them.
    $this->putJson('/api/v1/admin/settings', ['points' => ['item_completed' => 999]])->assertForbidden();
});

test('work done before points existed earns nothing: there is no backfill', function (): void {
    // A completion written without the model (as old rows were) never pays.
    DB::table('item_completions')->insert(['id' => fake()->uuid(), 'enrolment_id' => $this->adaEnrolment->id, 'module_item_id' => $this->video->id, 'completed_at' => now()->subDays(5), 'created_at' => now(), 'updated_at' => now()]);

    expect(engPoints())->toBe(0)->and(PointAward::query()->count())->toBe(0);
    // Doing it again is not "new" work: the learner's old completion stands, and no points are invented for it.
    $this->postJson(ENG."/learn/items/{$this->video->id}/complete")->assertOk();
    expect(engPoints())->toBe(0);
});

/* ====================================================== streaks ===================================================== */

test('the first learning action starts a streak, the next day extends it, and the same day counts once', function (): void {
    engComplete($this->video);
    expect(engStreak()->current_streak)->toBe(1)->and(engStreak()->longest_streak)->toBe(1);

    $this->travel(2)->hours();
    engComplete($this->doc);
    expect(engStreak()->current_streak)->toBe(1);

    $this->travelTo(Carbon::parse('2026-03-11 12:00:00', 'UTC'));
    $this->putJson(ENG."/learn/items/{$this->assignment->id}/submission", ['notes' => 'work'])->assertCreated();
    expect(engStreak()->current_streak)->toBe(2)->and(engStreak()->longest_streak)->toBe(2)->and(engStreak()->last_activity_date->toDateString())->toBe('2026-03-11');

    // A missed day (the 12th) breaks it; the longest streak is remembered.
    $this->travelTo(Carbon::parse('2026-03-13 12:00:00', 'UTC'));
    engQuizAttemptSubmitted();
    expect(engStreak()->current_streak)->toBe(1)->and(engStreak()->longest_streak)->toBe(2);
});

function engQuizAttemptSubmitted(): void
{
    test()->quiz->update(['max_attempts' => 5]);
    engSubmitQuiz(engQuizAttempt(1));
}

test('the day is the Lagos day: just before and just after midnight in Lagos are two days, though one UTC date', function (): void {
    // 22:30 UTC = 23:30 in Lagos on 10 March; 23:30 UTC = 00:30 in Lagos on 11 March. One UTC date, two Lagos days.
    $this->travelTo(Carbon::parse('2026-03-10 22:30:00', 'UTC'));
    engComplete($this->video);
    expect(engStreak()->last_activity_date->toDateString())->toBe('2026-03-10')->and(engStreak()->current_streak)->toBe(1);

    $this->travelTo(Carbon::parse('2026-03-10 23:30:00', 'UTC'));
    engComplete($this->doc);
    expect(engStreak()->last_activity_date->toDateString())->toBe('2026-03-11')->and(engStreak()->current_streak)->toBe(2);

    // Exactly 23:00 UTC is exactly midnight in Lagos: the new day. 22:59:59 UTC is still the old one.
    $this->travelTo(Carbon::parse('2026-03-11 22:59:59', 'UTC'));
    $this->putJson(ENG."/learn/items/{$this->assignment->id}/submission", ['notes' => 'late evening'])->assertCreated();
    expect(engStreak()->last_activity_date->toDateString())->toBe('2026-03-11')->and(engStreak()->current_streak)->toBe(2);

    $this->travelTo(Carbon::parse('2026-03-11 23:00:00', 'UTC'));
    $this->putJson(ENG."/learn/items/{$this->assignment->id}/submission", ['notes' => 'just after midnight'])->assertOk();
    // Editing is not a new action, so the day does not move; a first-time action does.
    expect(engStreak()->last_activity_date->toDateString())->toBe('2026-03-11');
    $this->quiz->update(['max_attempts' => 5]);
    engSubmitQuiz(engQuizAttempt(1));
    expect(engStreak()->last_activity_date->toDateString())->toBe('2026-03-12')->and(engStreak()->current_streak)->toBe(3);
});

test('only the learner\'s own learning actions count', function (): void {
    $this->quiz->update(['max_attempts' => 5]);

    // Staff grading, a timer auto-submit, class posts, logins and viewing do not count.
    $submission = AssignmentSubmission::query()->create([
        'enrolment_id' => $this->adaEnrolment->id, 'module_item_id' => $this->assignment->id, 'notes' => 'x', 'status' => 'submitted', 'is_late' => false, 'submitted_at' => now(),
    ]);
    StudentStreak::query()->delete();
    app(GradeSubmission::class)->handle(userWithRole('admissions-officer'), $submission, 30, null);
    $this->getJson(ENG.'/dashboard')->assertOk();
    $this->postJson(ENG.'/classroom/posts', ['type' => 'question', 'body' => 'Hello class'])->assertCreated();
    expect(engStreak())->toBeNull();

    $attempt = engQuizAttempt(1);
    QuizAttempt::query()->whereKey($attempt)->update(['expires_at' => now()->subMinute()]);
    app(SubmitQuizAttempt::class)->auto($attempt);
    expect(QuizAttempt::query()->findOrFail($attempt)->auto_submitted)->toBeTrue()->and(engStreak())->toBeNull();

    // A failed attempt the learner submits does count: it is learning.
    engSubmitQuiz(engQuizAttempt(1));
    expect(engStreak()->current_streak)->toBe(1);
});

test('a lapsed streak reads 0 at once, a streak that is only one day old still stands, and the nightly command tidies the rest', function (): void {
    StudentStreak::query()->create(['user_id' => $this->ada->id, 'current_streak' => 5, 'longest_streak' => 9, 'last_activity_date' => '2026-03-09']);

    // Last action was yesterday (Lagos): still alive, today is left to continue it.
    $this->getJson(ENG.'/progress')->assertJsonPath('data.streak', ['current' => 5, 'longest' => 9, 'last_activity_date' => '2026-03-09', 'active_today' => false]);

    // The 11th has no action either: the streak is gone, whether or not the command has run.
    $this->travelTo(Carbon::parse('2026-03-11 12:00:00', 'UTC'));
    $this->getJson(ENG.'/progress')->assertJsonPath('data.streak.current', 0)->assertJsonPath('data.streak.longest', 9);
    expect(engStreak()->current_streak)->toBe(5);

    $other = userWithRole('student');
    StudentStreak::query()->create(['user_id' => $other->id, 'current_streak' => 3, 'longest_streak' => 3, 'last_activity_date' => '2026-03-10']);

    $this->artisan('streaks:reset-lapsed')->expectsOutputToContain('Reset 1 lapsed')->assertSuccessful();
    expect(engStreak()->current_streak)->toBe(0)->and(engStreak()->longest_streak)->toBe(9)
        ->and(StudentStreak::query()->where('user_id', $other->id)->value('current_streak'))->toBe(3);

    // Running it again changes nothing.
    $this->artisan('streaks:reset-lapsed')->expectsOutputToContain('Reset 0 lapsed')->assertSuccessful();

    // The reset is judged on the Lagos day: at 22:30 UTC on the 11th it is still the 11th in Lagos, so a streak last
    // counted on the 10th survives; one hour later (the 12th in Lagos) it does not.
    $this->travelTo(Carbon::parse('2026-03-11 22:30:00', 'UTC'));
    $this->artisan('streaks:reset-lapsed')->assertSuccessful();
    expect(StudentStreak::query()->where('user_id', $other->id)->value('current_streak'))->toBe(3);
    $this->travelTo(Carbon::parse('2026-03-11 23:30:00', 'UTC'));
    $this->artisan('streaks:reset-lapsed')->assertSuccessful();
    expect(StudentStreak::query()->where('user_id', $other->id)->value('current_streak'))->toBe(0);
});

test('the nightly reset is on the schedule, just after midnight Lagos time', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'streaks:reset-lapsed'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('10 0 * * *')->and((string) $event->timezone)->toBe('Africa/Lagos');
});

test('seven days in a row earns the week-streak badge', function (): void {
    foreach (range(0, 6) as $day) {
        $this->travelTo(Carbon::parse('2026-03-10 12:00:00', 'UTC')->addDays($day));
        $this->postJson(ENG.'/classroom/posts', ['type' => 'question', 'body' => "Not a learning action {$day}"])->assertCreated();
    }
    expect(engStreak())->toBeNull();

    $items = [$this->video, $this->doc];
    foreach (range(0, 6) as $day) {
        $this->travelTo(Carbon::parse('2026-03-20 12:00:00', 'UTC')->addDays($day));
        $item = $items[$day] ?? ModuleItem::factory()->create(['level_module_id' => $this->module->id, 'sort_order' => 10 + $day, 'title' => "Extra {$day}"]);
        engComplete($item);
    }

    expect(engStreak()->current_streak)->toBe(7)->and(engStreak()->reached_seven_on->toDateString())->toBe('2026-03-26');
    $badge = collect($this->getJson(ENG.'/progress')->json('data.badges'))->firstWhere('key', 'week-streak');
    expect($badge['earned'])->toBeTrue()->and($badge['earned_at'])->toStartWith('2026-03-26');
});

/* ================================================== the leaderboard ================================================= */

test('learners are ranked by points; equal points go to whoever got there first', function (): void {
    [, $bola] = engLearner('Bola Okafor', points: 50, at: '2026-03-09 10:00:00');
    [, $chi] = engLearner('Chi Eze', points: 80, at: '2026-03-09 12:00:00');
    [, $dayo] = engLearner('Dayo Ade', points: 50, at: '2026-03-08 09:00:00');
    [, $emeka] = engLearner('Emeka Obi', points: 50, at: '2026-03-08 09:00:00');
    engAward($this->adaEnrolment, 30, '2026-03-09 11:00:00');

    $board = $this->getJson(ENG.'/leaderboard')->assertOk()->json('data');
    $names = array_column($board['entries'], 'name');

    // 80 first. Then the three on 50: Dayo and Emeka share the earliest time, so the enrolment id decides; Bola got there
    // later. Ada (30) is last.
    expect($names[0])->toBe('Chi E.')
        ->and(array_slice($names, 3))->toBe(['Bola O.', 'Ada O.'])
        ->and([$names[1], $names[2]])->toEqualCanonicalizing(['Dayo A.', 'Emeka O.'])
        ->and(array_column($board['entries'], 'rank'))->toBe([1, 2, 3, 4, 5])
        ->and(array_column($board['entries'], 'points'))->toBe([80, 50, 50, 50, 30]);

    // The tie between Dayo and Emeka is stable: lower enrolment id first.
    $tied = collect([$dayo, $emeka])->sortBy('id')->first();
    expect($names[1])->toBe($tied->id === $dayo->id ? 'Dayo A.' : 'Emeka O.');

    // The caller's own standing.
    expect($board['me'])->toMatchArray(['rank' => 5, 'points' => 30, 'visible' => true]);

    // Same points and the same moment is the only case left to the id; reaching the total earlier always wins.
    engAward($bola, 0 + 30, '2026-03-07 08:00:00');
    // Bola now has 80 like Chi, but her last award (10:00) is earlier than Chi's (12:00), so she is ahead.
    expect(array_slice(array_column($this->getJson(ENG.'/leaderboard')->json('data.entries'), 'name'), 0, 2))->toBe(['Bola O.', 'Chi E.']);
    expect($chi->id)->not->toBeEmpty();
});

test('a learner who opted out shows as an anonymous learner with no points and no reference', function (): void {
    [$bola, $bolaEnrolment] = engLearner('Bola Okafor', points: 90);
    engLearner('Chi Eze', points: 60);
    engAward($this->adaEnrolment, 40);
    StudentProfile::query()->create(['user_id' => $bola->id, 'leaderboard_visible' => false]);

    $board = $this->getJson(ENG.'/leaderboard')->assertOk()->json('data.entries');

    expect($board[0])->toBe(['rank' => 1, 'ref' => null, 'name' => 'Anonymous learner', 'points' => null, 'is_me' => false])
        ->and($board[1]['name'])->toBe('Chi E.')->and($board[1]['points'])->toBe(60)
        ->and($board[2])->toMatchArray(['name' => 'Ada O.', 'points' => 40, 'is_me' => true]);

    $raw = json_encode($board);
    expect($raw)->not->toContain('Bola')->not->toContain('Okafor')->not->toContain($bolaEnrolment->id)->not->toContain('90');

    // The opted-out learner still sees themselves, in full.
    Sanctum::actingAs($bola);
    $own = $this->getJson(ENG.'/leaderboard')->assertOk()->json('data');
    expect($own['entries'][0])->toMatchArray(['rank' => 1, 'name' => 'Bola O.', 'points' => 90, 'is_me' => true])
        ->and($own['me'])->toMatchArray(['rank' => 1, 'points' => 90, 'visible' => false]);

    // Opting back in shows them again.
    StudentProfile::query()->where('user_id', $bola->id)->update(['leaderboard_visible' => true]);
    Sanctum::actingAs($this->ada);
    expect($this->getJson(ENG.'/leaderboard')->json('data.entries.0'))->toMatchArray(['name' => 'Bola O.', 'points' => 90]);
});

test('my own rank is shown even when I am outside the top N', function (): void {
    foreach ([['Bola Okafor', 90], ['Chi Eze', 80], ['Dayo Ade', 70]] as [$name, $points]) {
        engLearner($name, points: $points);
    }
    engAward($this->adaEnrolment, 10);

    $board = $this->getJson(ENG.'/leaderboard?top=2')->assertOk()->json('data');

    expect($board['top'])->toBe(2)->and(array_column($board['entries'], 'name'))->toBe(['Bola O.', 'Chi E.'])
        ->and($board['me'])->toMatchArray(['rank' => 4, 'points' => 10]);

    // Default is 10; a learner with no points is not ranked.
    expect($this->getJson(ENG.'/leaderboard')->json('data.top'))->toBe(10);
    PointAward::query()->where('enrolment_id', $this->adaEnrolment->id)->delete();
    $none = $this->getJson(ENG.'/leaderboard')->json('data');
    expect($none['me'])->toMatchArray(['rank' => null, 'points' => 0])->and($none['entries'])->toHaveCount(3);
});

test('the leaderboard never carries emails, user ids, enrolment ids or anything but an opaque reference', function (): void {
    [$bola, $bolaEnrolment] = engLearner('Bola Okafor', points: 50);
    engAward($this->adaEnrolment, 20);

    $response = $this->getJson(ENG.'/leaderboard')->assertOk();
    $raw = $response->getContent();

    foreach (['@example.com', 'ada@gmail.com', $bola->id, $bolaEnrolment->id, $this->ada->id, $this->adaEnrolment->id, 'Okafor', $this->cohort->id.'x'] as $secret) {
        expect($raw)->not->toContain($secret);
    }

    $refs = array_column($response->json('data.entries'), 'ref');
    expect($refs)->each->toMatch('/^[0-9a-f]{16}$/')
        ->and(array_unique($refs))->toHaveCount(2)
        ->and($refs)->not->toContain($bolaEnrolment->id)
        // Stable between calls, so a client can key a row on it.
        ->and(array_column($this->getJson(ENG.'/leaderboard')->json('data.entries'), 'ref'))->toBe($refs)
        ->and($response->json('data.me.ref'))->toBe($refs[1]);
});

test('only this cohort\'s active learners are ranked: not other cohorts, withdrawn places, or closed accounts', function (): void {
    engLearner('Bola Okafor', points: 10);
    engLearner('Other Cohort', $this->otherCohort, points: 999);
    [, $gone] = engLearner('Withdrawn Learner', points: 500);
    $gone->update(['status' => EnrolmentStatus::Withdrawn]);
    [$closed] = engLearner('Closed Account', points: 400);
    $closed->forceFill(['is_active' => false])->save();
    [$finished, $finishedEnrolment] = engLearner('Finished Learner', points: 20);
    $finishedEnrolment->update(['status' => EnrolmentStatus::Completed]);

    expect(array_column($this->getJson(ENG.'/leaderboard')->json('data.entries'), 'name'))->toBe(['Finished L.', 'Bola O.']);
    expect($finished->id)->not->toBeEmpty();
});

test('the leaderboard and progress are scoped to my own cohorts: the same 404 as a missing one', function (): void {
    engLearner('Other Cohort', $this->otherCohort, points: 5);

    foreach (['/leaderboard', '/progress'] as $path) {
        $foreign = $this->getJson(ENG."{$path}?cohort_id={$this->otherCohort->id}")->assertNotFound();
        $missing = $this->getJson(ENG."{$path}?cohort_id=".fake()->uuid())->assertNotFound();
        expect($foreign->json())->toBe($missing->json());
    }

    $this->adaEnrolment->update(['status' => EnrolmentStatus::Withdrawn]);
    $this->getJson(ENG.'/leaderboard')->assertStatus(409)->assertJsonPath('code', 'NO_ACTIVE_COHORT');
    $this->getJson(ENG.'/progress')->assertStatus(409)->assertJsonPath('code', 'NO_ACTIVE_COHORT');

    // A learner in two cohorts picks one.
    $this->adaEnrolment->update(['status' => EnrolmentStatus::Active]);
    $second = engEnrolment($this->ada, $this->otherCohort);
    engAward($second, 7);
    expect($this->getJson(ENG."/leaderboard?cohort_id={$this->otherCohort->id}")->json('data.me.points'))->toBe(7)
        ->and($this->getJson(ENG."/progress?cohort_id={$this->otherCohort->id}")->json('data.points.total'))->toBe(7);
});

test('the top parameter is bounded', function (): void {
    foreach (['0', '51', 'abc', '-1', '2.5'] as $bad) {
        $this->getJson(ENG."/leaderboard?top={$bad}")->assertUnprocessable();
    }

    $this->getJson(ENG.'/leaderboard?top=50')->assertOk();
    $this->getJson(ENG.'/leaderboard?top=1')->assertOk();
});

test('a finished learner can still read the leaderboard and progress', function (): void {
    engAward($this->adaEnrolment, 10);
    $this->adaEnrolment->update(['status' => EnrolmentStatus::Completed]);

    $this->getJson(ENG.'/leaderboard')->assertOk()->assertJsonPath('data.me.points', 10);
    $this->getJson(ENG.'/progress')->assertOk()->assertJsonPath('data.enrolment.status', 'completed');
});

/* ============================================== progress and criteria =============================================== */

test('progress shows live completion, attendance, the recorded grade, points, streak, badges and the criteria', function (): void {
    engComplete($this->video);
    engComplete($this->doc);

    foreach ([[true, '2026-03-02'], [true, '2026-03-03'], [false, '2026-03-04']] as [$present, $day]) {
        $session = ClassSession::factory()->create(['cohort_id' => $this->cohort->id, 'starts_at' => "{$day} 09:00:00", 'ends_at' => "{$day} 11:00:00"]);
        SessionAttendance::query()->create(['class_session_id' => $session->id, 'enrolment_id' => $this->adaEnrolment->id, 'present' => $present]);
    }

    $data = $this->getJson(ENG.'/progress')->assertOk()->json('data');

    expect($data['cohort'])->toBe(['id' => $this->cohort->id, 'name' => 'Cohort A'])
        ->and($data['completion_percent'])->toBe(50)
        ->and($data['progress'])->toBe(['completed' => 2, 'total' => 4])
        ->and($data['attendance'])->toBe(['percent' => 66.7, 'sessions_recorded' => 3, 'sessions_attended' => 2])
        ->and($data['average_grade'])->toBeNull()
        ->and($data['points'])->toBe(['total' => 20])
        ->and($data['streak'])->toMatchArray(['current' => 1, 'longest' => 1, 'active_today' => true])
        ->and(array_column($data['badges'], 'key'))->toBe(['first-lesson', 'quiz-ace', 'week-streak', 'full-attendance', 'course-complete', 'certified', 'helpful'])
        ->and($data['certificate']['issued'])->toBeNull();
});

test('the certificate criteria are the admin rules: edit them in admin and the learner sees the change', function (): void {
    EnrolmentAssessment::query()->create(['enrolment_id' => $this->adaEnrolment->id, 'completion_percent' => 85, 'average_grade' => 70, 'capstone_approved' => true]);
    foreach (range(1, 5) as $n) {
        $session = ClassSession::factory()->create(['cohort_id' => $this->cohort->id, 'starts_at' => "2026-03-0{$n} 09:00:00", 'ends_at' => "2026-03-0{$n} 11:00:00"]);
        SessionAttendance::query()->create(['class_session_id' => $session->id, 'enrolment_id' => $this->adaEnrolment->id, 'present' => $n <= 4]);
    }
    $criteria = fn () => collect($this->getJson(ENG.'/progress')->json('data.certificate.criteria'))->keyBy('key');

    // The defaults: completion 90, attendance 80, grade 60, capstone required. 85% completion misses, 80% attendance meets.
    $now = $criteria();
    expect($now['completion'])->toMatchArray(['required' => 90, 'value' => 85, 'met' => false])
        ->and($now['attendance'])->toMatchArray(['required' => 80, 'value' => 80.0, 'met' => true])
        ->and($now['grade'])->toMatchArray(['required' => 60, 'value' => 70, 'met' => true])
        ->and($now['capstone'])->toMatchArray(['required' => true, 'value' => true, 'met' => true])
        ->and($this->getJson(ENG.'/progress')->json('data.certificate'))->toMatchArray(['rules_met' => false, 'ready' => false]);

    // Staff change the rules through the admin API.
    actingAsRole('super-admin');
    $this->putJson('/api/v1/admin/certificates/rules', ['min_completion' => 80, 'min_attendance' => 90, 'min_grade' => 75, 'require_capstone' => false])->assertOk();
    Sanctum::actingAs($this->ada);

    $after = $criteria();
    expect($after['completion'])->toMatchArray(['required' => 80, 'met' => true])
        ->and($after['attendance'])->toMatchArray(['required' => 90, 'met' => false])
        ->and($after['grade'])->toMatchArray(['required' => 75, 'met' => false])
        ->and($after['capstone'])->toMatchArray(['required' => false, 'met' => true]);

    // And switched off entirely.
    actingAsRole('super-admin');
    $this->putJson('/api/v1/admin/certificates/rules', ['min_completion' => 0, 'min_attendance' => 0, 'min_grade' => 0, 'require_capstone' => false])->assertOk();
    Sanctum::actingAs($this->ada);
    expect(collect($criteria())->pluck('met')->unique()->all())->toBe([true])
        ->and($this->getJson(ENG.'/progress')->json('data.certificate'))->toMatchArray(['rules_met' => true, 'ready' => true]);
});

test('every criterion met is exactly what the admin side calls rules met, for every combination', function (): void {
    $eligibility = app(CertificateEligibility::class);
    $session = ClassSession::factory()->create(['cohort_id' => $this->cohort->id, 'starts_at' => '2026-03-02 09:00:00', 'ends_at' => '2026-03-02 11:00:00']);

    foreach ([[95, 80, true], [95, 80, false], [50, 80, true], [95, 30, true], [null, null, false]] as [$completion, $grade, $capstone]) {
        foreach ([true, false] as $present) {
            EnrolmentAssessment::query()->updateOrCreate(['enrolment_id' => $this->adaEnrolment->id], ['completion_percent' => $completion, 'average_grade' => $grade, 'capstone_approved' => $capstone]);
            SessionAttendance::query()->updateOrCreate(['class_session_id' => $session->id, 'enrolment_id' => $this->adaEnrolment->id], ['present' => $present]);

            $shown = $this->getJson(ENG.'/progress')->json('data.certificate');
            $admin = $eligibility->evaluate($this->adaEnrolment->refresh());

            expect($shown['rules_met'])->toBe($admin['rules_met'])
                ->and(! in_array(false, array_column($shown['criteria'], 'met'), true))->toBe($admin['rules_met'])
                ->and($shown['ready'])->toBe($admin['ready']);
        }
    }
});

test('a learner a facilitator recommended is ready, without the recommendation itself being shown', function (): void {
    EnrolmentAssessment::query()->create(['enrolment_id' => $this->adaEnrolment->id, 'completion_percent' => 10, 'facilitator_recommended' => true]);

    $response = $this->getJson(ENG.'/progress')->assertOk();

    expect($response->json('data.certificate.ready'))->toBeTrue()->and($response->json('data.certificate.rules_met'))->toBeFalse()
        ->and($response->getContent())->not->toContain('recommend');
});

test('progress works for a learner with nothing recorded yet', function (): void {
    $data = $this->getJson(ENG.'/progress')->assertOk()->json('data');

    expect($data['completion_percent'])->toBe(0)->and($data['attendance']['percent'])->toBeNull()->and($data['average_grade'])->toBeNull()
        ->and($data['points']['total'])->toBe(0)->and($data['streak']['current'])->toBe(0)
        ->and(collect($data['certificate']['criteria'])->firstWhere('key', 'attendance')['met'])->toBeFalse();
});

/* ===================================================== badges ====================================================== */

test('badges follow their rules and come from real records', function (): void {
    $badges = fn () => collect($this->getJson(ENG.'/progress')->json('data.badges'))->keyBy('key');
    expect($badges()->pluck('earned')->unique()->all())->toBe([false]);

    // first-lesson
    engComplete($this->video);
    expect($badges()['first-lesson'])->toMatchArray(['earned' => true])->and($badges()['first-lesson']['earned_at'])->toStartWith('2026-03-10');

    // quiz-ace: 2 of 3 passes the default mark but is not perfect; 3 of 3 is.
    $this->quiz->update(['max_attempts' => 5, 'pass_percent' => 60]);
    engSubmitQuiz(engQuizAttempt(2));
    expect($badges()['quiz-ace']['earned'])->toBeFalse();
    QuizAttempt::query()->delete();
    engSubmitQuiz(engQuizAttempt(3));
    expect($badges()['quiz-ace']['earned'])->toBeTrue();

    // full-attendance needs 5 recorded sessions, all attended.
    $sessions = collect(range(1, 5))->map(fn (int $n) => ClassSession::factory()->create(['cohort_id' => $this->cohort->id, 'starts_at' => "2026-03-0{$n} 09:00:00", 'ends_at' => "2026-03-0{$n} 11:00:00"]));
    foreach ($sessions->take(4) as $session) {
        SessionAttendance::query()->create(['class_session_id' => $session->id, 'enrolment_id' => $this->adaEnrolment->id, 'present' => true]);
    }
    expect($badges()['full-attendance']['earned'])->toBeFalse();
    SessionAttendance::query()->create(['class_session_id' => $sessions[4]->id, 'enrolment_id' => $this->adaEnrolment->id, 'present' => true]);
    expect($badges()['full-attendance']['earned'])->toBeTrue();
    SessionAttendance::query()->where('class_session_id', $sessions[2]->id)->update(['present' => false]);
    expect($badges()['full-attendance']['earned'])->toBeFalse();

    // certified: an issued certificate counts; a revoked one does not.
    $certificate = Certificate::factory()->create(['enrolment_id' => $this->adaEnrolment->id, 'programme_id' => $this->programme->id]);
    expect($badges()['certified']['earned'])->toBeTrue();
    $certificate->update(['status' => CertificateStatus::Revoked]);
    expect($badges()['certified']['earned'])->toBeFalse();

    // week-streak from a stored streak.
    StudentStreak::query()->updateOrCreate(['user_id' => $this->ada->id], ['current_streak' => 0, 'longest_streak' => 7, 'last_activity_date' => '2026-02-01', 'reached_seven_on' => '2026-02-01']);
    expect($badges()['week-streak']['earned'])->toBeTrue();
});

test('course-complete needs every lesson done', function (): void {
    $programme = Programme::factory()->create();
    $level = ProgrammeLevel::factory()->create(['programme_id' => $programme->id]);
    $module = LevelModule::factory()->create(['programme_level_id' => $level->id, 'is_published' => true, 'sort_order' => 1]);
    $only = ModuleItem::factory()->create(['level_module_id' => $module->id, 'title' => 'Only lesson']);
    $cohort = Cohort::factory()->create(['programme_id' => $programme->id, 'start_date' => now()->subDay()->toDateString()]);
    $user = userWithRole('student', ['email' => 'solo@example.com']);
    engEnrolment($user, $cohort);
    Sanctum::actingAs($user);

    expect(collect($this->getJson(ENG.'/progress')->json('data.badges'))->firstWhere('key', 'course-complete')['earned'])->toBeFalse();
    engComplete($only);
    expect(collect($this->getJson(ENG.'/progress')->json('data.badges'))->firstWhere('key', 'course-complete')['earned'])->toBeTrue();
});

test('helpful needs 10 likes from classmates on my own visible posts: not my own likes, staff posts or removed posts', function (): void {
    $mine = ClassroomPost::factory()->create(['cohort_id' => $this->cohort->id, 'author_id' => $this->ada->id]);
    $removed = ClassroomPost::factory()->create(['cohort_id' => $this->cohort->id, 'author_id' => $this->ada->id, 'removed_at' => now()]);
    $staff = ClassroomPost::factory()->create(['cohort_id' => $this->cohort->id, 'author_id' => $this->ada->id, 'posted_as_admin' => true]);
    $helpful = fn () => collect($this->getJson(ENG.'/progress')->json('data.badges'))->firstWhere('key', 'helpful')['earned'];

    $fans = User::factory()->count(12)->create();
    foreach ($fans->take(8) as $fan) {
        ClassroomLike::factory()->create(['classroom_post_id' => $mine->id, 'user_id' => $fan->id]);
    }
    ClassroomLike::factory()->create(['classroom_post_id' => $mine->id, 'user_id' => $this->ada->id]);
    foreach ($fans->slice(8) as $fan) {
        ClassroomLike::factory()->create(['classroom_post_id' => $removed->id, 'user_id' => $fan->id]);
        ClassroomLike::factory()->create(['classroom_post_id' => $staff->id, 'user_id' => $fan->id]);
    }
    expect($helpful())->toBeFalse();

    foreach ($fans->slice(8, 2) as $fan) {
        ClassroomLike::factory()->create(['classroom_post_id' => $mine->id, 'user_id' => $fan->id]);
    }
    expect($helpful())->toBeTrue();
});

/* ================================================== certificates ==================================================== */

function engCertificate(Enrolment $enrolment, array $attributes = [], bool $withPdf = true): Certificate
{
    $certificate = Certificate::factory()->create([
        'enrolment_id' => $enrolment->id, 'active_enrolment_id' => $enrolment->id, 'programme_id' => test()->programme->id,
        'holder_name' => 'Ada Obi', ...$attributes,
    ]);

    if ($withPdf) {
        $path = "certificates/{$certificate->number}.pdf";
        Storage::disk('local')->put($path, '%PDF-1.4 certificate');
        $certificate->forceFill(['pdf_path' => $path])->save();
    }

    return $certificate->refresh();
}

test('my certificates are the issued ones tied to my own enrolments, never matched by name', function (): void {
    $mine = engCertificate($this->adaEnrolment, ['number' => 'TFN-CERT-0001']);
    $revoked = engCertificate(engEnrolment($this->ada, $this->otherCohort), ['number' => 'TFN-CERT-0002', 'status' => CertificateStatus::Revoked, 'revoked_at' => now()]);
    [, $bolaEnrolment] = engLearner('Bola Okafor');
    engCertificate($bolaEnrolment, ['number' => 'TFN-CERT-0003']);
    // An older certificate with my name on it but no enrolment cannot be tied to me.
    Certificate::factory()->create(['number' => 'TFN-CERT-0004', 'holder_name' => 'Ada Obi', 'programme_id' => $this->programme->id]);
    $deleted = engCertificate($this->adaEnrolment, ['number' => 'TFN-CERT-0005', 'active_enrolment_id' => null]);
    $deleted->delete();

    $response = $this->getJson(ENG.'/certificates')->assertOk();
    $rows = $response->json('data');

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray([
            'id' => $mine->id, 'number' => 'TFN-CERT-0001', 'level' => 'Beginner', 'pdf_ready' => true,
            'programme' => ['id' => $this->programme->id, 'name' => 'Web Development'],
        ])
        ->and($rows[0]['download_url'])->toContain('signature=')
        ->and($rows[0]['issued_at'])->toBeString()
        ->and($response->getContent())->not->toContain('TFN-CERT-0002')->not->toContain('TFN-CERT-0003')->not->toContain('TFN-CERT-0004')->not->toContain('revoke')->not->toContain('pdf_path');
    expect($revoked->status)->toBe(CertificateStatus::Revoked);

    $this->getJson(ENG."/certificates/{$mine->id}")->assertOk()->assertJsonPath('data.number', 'TFN-CERT-0001');
    foreach ([$revoked->id, Certificate::query()->where('number', 'TFN-CERT-0003')->value('id'), Certificate::query()->where('number', 'TFN-CERT-0004')->value('id'), $deleted->id, fake()->uuid()] as $id) {
        $this->getJson(ENG."/certificates/{$id}")->assertNotFound();
    }
});

test('a revoked certificate disappears at once; a reissue shows only the new one', function (): void {
    $old = engCertificate($this->adaEnrolment, ['number' => 'TFN-CERT-0010']);
    $url = $this->getJson(ENG.'/certificates')->json('data.0.download_url');
    $this->get($url)->assertOk();

    $old->forceFill(['status' => CertificateStatus::Revoked, 'revoked_at' => now(), 'active_enrolment_id' => null])->save();
    $this->getJson(ENG.'/certificates')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(ENG."/certificates/{$old->id}")->assertNotFound();
    $this->get($url)->assertForbidden();
    $this->getJson(ENG.'/progress')->assertJsonPath('data.certificate.issued', null);

    $new = engCertificate($this->adaEnrolment, ['number' => 'TFN-CERT-0011', 'reissued_from_id' => $old->id]);
    $rows = $this->getJson(ENG.'/certificates')->json('data');
    expect($rows)->toHaveCount(1)->and($rows[0]['number'])->toBe('TFN-CERT-0011')
        ->and($this->getJson(ENG.'/progress')->json('data.certificate.issued.number'))->toBe('TFN-CERT-0011');
    expect($new->id)->not->toBe($old->id);
});

test('the PDF downloads through a signed link, and the same link is refused once anything behind it changes', function (): void {
    $certificate = engCertificate($this->adaEnrolment, ['number' => 'TFN-CERT-0020']);
    $url = $this->getJson(ENG.'/certificates')->json('data.0.download_url');

    $response = $this->get($url)->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Disposition'))->toContain('TFN-CERT-0020.pdf')
        ->and($response->streamedContent())->toBe('%PDF-1.4 certificate');

    // Tampered, unsigned, or issued to someone else.
    [, $bolaEnrolment] = engLearner('Bola Okafor');
    $bola = User::query()->findOrFail($bolaEnrolment->user_id);
    $this->get(str_replace($this->ada->id, $bola->id, $url))->assertForbidden();
    $this->get($url.'x')->assertForbidden();
    $this->get(URL::route('student.signed.certificates.pdf', ['certificate' => $certificate->id, 'u' => $this->ada->id]))->assertForbidden();

    // A valid link for Bola cannot fetch Ada's certificate.
    $bolasLink = URL::temporarySignedRoute('student.signed.certificates.pdf', now()->addMinutes(5), ['certificate' => $certificate->id, 'u' => $bola->id]);
    $this->get($bolasLink)->assertForbidden();

    // Expired.
    $this->travel(11)->minutes();
    $this->get($url)->assertForbidden();
    $this->travelTo(Carbon::parse('2026-03-10 12:00:00', 'UTC'));

    $fresh = fn () => URL::temporarySignedRoute('student.signed.certificates.pdf', now()->addMinutes(5), ['certificate' => $certificate->id, 'u' => $this->ada->id]);
    $this->get($fresh())->assertOk();

    $this->ada->forceFill(['must_change_password' => true])->save();
    $this->get($fresh())->assertForbidden();
    $this->ada->forceFill(['must_change_password' => false, 'is_active' => false])->save();
    $this->get($fresh())->assertForbidden();
    $this->ada->forceFill(['is_active' => true])->save();
    $this->get($fresh())->assertOk();

    Role::query()->where('name', 'student')->firstOrFail()->revokePermissionTo('student-certificates.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->get($fresh())->assertForbidden();
});

test('a certificate whose PDF is not ready has no link, and asking for it starts the rendering', function (): void {
    Queue::fake();
    $certificate = engCertificate($this->adaEnrolment, ['number' => 'TFN-CERT-0030'], withPdf: false);

    $row = $this->getJson(ENG.'/certificates')->json('data.0');
    expect($row['pdf_ready'])->toBeFalse()->and($row['download_url'])->toBeNull();

    $link = URL::temporarySignedRoute('student.signed.certificates.pdf', now()->addMinutes(5), ['certificate' => $certificate->id, 'u' => $this->ada->id]);
    $this->get($link)->assertStatus(202);
    Queue::assertPushed(GenerateCertificatePdf::class, fn ($job) => $job->certificateId === $certificate->id);
});

test('the certificate list follows the shared list rules', function (): void {
    foreach ([1 => '2026-01-01', 2 => '2026-02-01', 3 => '2026-03-01'] as $n => $date) {
        engCertificate(engEnrolment($this->ada, Cohort::factory()->create(['programme_id' => $this->programme->id])), ['number' => "TFN-CERT-010{$n}", 'issued_at' => Carbon::parse($date)]);
    }

    expect(array_column($this->getJson(ENG.'/certificates')->json('data'), 'number'))->toBe(['TFN-CERT-0103', 'TFN-CERT-0102', 'TFN-CERT-0101'])
        ->and(array_column($this->getJson(ENG.'/certificates?sort=issued_at')->json('data'), 'number'))->toBe(['TFN-CERT-0101', 'TFN-CERT-0102', 'TFN-CERT-0103'])
        ->and(array_column($this->getJson(ENG.'/certificates?q=0102')->json('data'), 'number'))->toBe(['TFN-CERT-0102'])
        ->and($this->getJson(ENG.'/certificates?per_page=2')->json('data'))->toHaveCount(2)
        ->and($this->getJson(ENG.'/certificates?per_page=2&page=2')->json('data'))->toHaveCount(1);

    foreach (['filter[status]=revoked', 'filter[x]=1', 'sort=number', 'sort=-holder_name', 'per_page=0', 'per_page=101', 'per_page=abc', 'page=0'] as $bad) {
        $this->getJson(ENG."/certificates?{$bad}")->assertUnprocessable();
    }
});

/* ===================================================== access ====================================================== */

test('guests get 401, other roles 403, a pending password change and a deactivated account are blocked', function (): void {
    $routes = [
        ['GET', ENG.'/progress'],
        ['GET', ENG.'/leaderboard'],
        ['GET', ENG.'/certificates'],
        ['GET', ENG.'/certificates/'.fake()->uuid()],
    ];

    app('auth')->forgetGuards();
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url)->assertUnauthorized();
    }

    foreach (['instructor', 'admissions-officer', 'support'] as $role) {
        Sanctum::actingAs(userWithRole($role));

        foreach ($routes as [$method, $url]) {
            $this->json($method, $url)->assertForbidden();
        }
    }

    $this->ada->forceFill(['must_change_password' => true])->save();
    Sanctum::actingAs($this->ada);
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url)->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }

    $this->ada->forceFill(['must_change_password' => false, 'is_active' => false])->save();
    Sanctum::actingAs($this->ada);
    foreach ($routes as [$method, $url]) {
        $this->json($method, $url)->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');
    }
});

test('progress and the leaderboard need achievements, certificates need their own permission', function (): void {
    engWithoutPermission($this->ada, 'student-certificates.view');
    $this->getJson(ENG.'/certificates')->assertForbidden();
    $this->getJson(ENG.'/progress')->assertOk();

    engWithoutPermission($this->ada, 'student-achievements.view');
    $this->getJson(ENG.'/progress')->assertForbidden();
    $this->getJson(ENG.'/leaderboard')->assertForbidden();
    $this->getJson(ENG.'/dashboard')->assertOk();

    foreach (['student-achievements.view', 'student-certificates.view'] as $name) {
        foreach (['admin', 'admissions-officer', 'support', 'instructor'] as $role) {
            expect(Role::query()->where('name', $role)->firstOrFail()->hasPermissionTo($name))->toBeFalse();
        }
    }
});

test('the home screen shows the same points, streak and badges as progress', function (): void {
    engComplete($this->video);

    $home = $this->getJson(ENG.'/dashboard')->assertOk()->json('data');
    $progress = $this->getJson(ENG.'/progress')->json('data');

    expect($home['points'])->toBe($progress['points'])->and($home['streak'])->toBe($progress['streak'])->and($home['badges'])->toBe($progress['badges']);
});

test('progress and the leaderboard make a fixed number of queries however much data there is', function (): void {
    $serial = 0;
    $measure = function (int $learners, string $path) use (&$serial): int {
        foreach (range(1, $learners) as $n) {
            $serial++;
            [, $enrolment] = engLearner("Learner {$serial}", points: $serial * 5);
            AuditLog::query()->count();
            ClassroomPost::factory()->create(['cohort_id' => $this->cohort->id, 'author_id' => $enrolment->user_id]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(ENG.$path)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    foreach (['/progress', '/leaderboard', '/certificates', '/dashboard'] as $path) {
        $this->getJson(ENG.$path)->assertOk(); // warm the permission cache
        $small = $measure(2, $path);
        $large = $measure(8, $path);
        expect($large)->toBe($small);
    }
});
