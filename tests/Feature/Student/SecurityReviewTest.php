<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\Certificate;
use App\Models\ClassroomPost;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\PointAward;
use App\Models\Programme;
use App\Models\ScholarshipApplicationDetail;
use App\Models\User;
use App\Notifications\StudentNoticeNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/*
| Stage 11 security review. Each test is the evidence for one line of docs/student/security-review.md.
*/

const SEC = '/api/v1/student';

beforeEach(function (): void {
    seedRolesAndPermissions();

    $this->programme = Programme::factory()->create();
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'name' => 'Cohort A']);

    $this->ada = userWithRole('student', ['email' => 'ada@gmail.com', 'name' => 'Ada Obi']);
    $this->adaEnrolment = secEnrolment($this->ada, $this->cohort);

    $this->bola = userWithRole('student', ['email' => 'bola.secret@gmail.com', 'name' => 'Bola Secretson', 'phone' => '08099990000']);
    $this->bolaEnrolment = secEnrolment($this->bola, $this->cohort);
});

function secEnrolment(User $user, Cohort $cohort): Enrolment
{
    $app = Application::factory()->create([
        'programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id, 'email' => $user->email, 'name' => $user->name,
        'phone' => $user->phone ?? '08011112222', 'status' => ApplicationStatus::Enrolled,
    ]);

    return Enrolment::factory()->create([
        'application_id' => $app->id, 'programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id, 'user_id' => $user->id,
        'status' => EnrolmentStatus::Active, 'activated_at' => now()->subDay(),
    ]);
}

/**
 * Everything a second learner could leave lying around, so a leak has something to leak.
 *
 * @return array<string, string>
 */
function secSeedTheirData(): array
{
    $t = test();
    $post = ClassroomPost::factory()->create(['cohort_id' => $t->cohort->id, 'author_id' => $t->bola->id, 'type' => 'question', 'body' => 'Bola asks something']);
    ClassroomPost::factory()->create(['cohort_id' => $t->cohort->id, 'author_id' => $t->bola->id, 'type' => 'discussion', 'parent_id' => $post->id, 'body' => 'Bola replies']);
    ClassroomPost::factory()->create(['cohort_id' => $t->cohort->id, 'author_id' => userWithRole('support')->id, 'type' => 'announcement', 'posted_as_admin' => true, 'body' => 'Staff note']);
    ClassroomPost::factory()->create(['cohort_id' => $t->cohort->id, 'author_id' => $t->bola->id, 'type' => 'discussion', 'body' => 'Removed', 'removed_at' => now(), 'removed_by' => $t->bola->id, 'remove_reason' => 'REMOVAL-REASON-SECRET']);

    foreach ([$t->adaEnrolment, $t->bolaEnrolment] as $enrolment) {
        PointAward::query()->create(['enrolment_id' => $enrolment->id, 'source_type' => 'item_completed', 'source_id' => (string) Str::uuid(), 'points' => 10, 'awarded_at' => now()]);
    }

    Certificate::factory()->create(['enrolment_id' => $t->bolaEnrolment->id, 'active_enrolment_id' => $t->bolaEnrolment->id, 'programme_id' => $t->programme->id, 'holder_name' => 'Bola Secretson', 'number' => 'TFN-CERT-9001']);
    $t->bola->notifications()->create(['id' => (string) Str::uuid(), 'type' => StudentNoticeNotification::ANNOUNCEMENT, 'data' => ['title' => 'BOLA-PRIVATE-NOTICE', 'body' => 'x']]);

    $scholarship = Application::factory()->create(['email' => $t->bola->email, 'name' => 'Bola Secretson', 'programme_id' => $t->programme->id]);
    ScholarshipApplicationDetail::factory()->create(['application_id' => $scholarship->id, 'financial_circumstances' => 'FINANCE-SECRET', 'decision_note' => 'DECISION-SECRET', 'document_path' => 'docs/DOC-SECRET.pdf']);

    return ['post' => $post->id];
}

/**
 * @return list<string>
 */
function secReadEndpoints(string $postId): array
{
    $cohort = test()->cohort->id;

    return [
        '/state', '/dashboard', '/progress', '/leaderboard', '/classroom/posts', "/classroom/posts/{$postId}", "/classroom/posts/{$postId}/replies",
        '/schedule/upcoming', '/schedule/past', '/schedule/attendance-summary', '/schedule/feed', '/certificates', '/notifications', '/notifications/unread-count',
        '/payments', '/applications', '/profile', '/notification-preferences', '/leaderboard-visibility', '/scholarship-applications', "/learn/modules?cohort_id={$cohort}",
    ];
}

/**
 * @return list<string>
 */
function secKeys(mixed $value): array
{
    $keys = [];

    if (is_array($value)) {
        foreach ($value as $key => $child) {
            if (is_string($key)) {
                $keys[] = $key;
            }
            $keys = [...$keys, ...secKeys($child)];
        }
    }

    return $keys;
}

/**
 * @return list<string>
 */
function secStrings(mixed $value): array
{
    if (is_string($value)) {
        return [$value];
    }

    return is_array($value) ? array_merge([], ...array_map('secStrings', array_values($value))) : [];
}

// ── no leaks to another learner ─────────────────────────────────────────────

test('no student read endpoint exposes another learner or any internal field', function (): void {
    $ids = secSeedTheirData();
    Sanctum::actingAs($this->ada);

    $forbiddenKeys = [
        'decision_note', 'financial_circumstances', 'document_path', 'consent_ip', 'ip_address', 'user_agent', 'metadata', 'remove_reason', 'removed_by',
        'internal_note', 'internal_notes', 'correct_option', 'correct_answer', 'correct_index', 'is_correct', 'explanation', 'password', 'remember_token',
        'token_hash', 'status_token', 'gateway_response', 'audit', 'email_verified_at', 'notifiable_id', 'notifiable_type',
    ];
    $theirs = [
        $this->bola->email, '08099990000', $this->bola->id, $this->bolaEnrolment->id, $this->bolaEnrolment->application_id,
        'Secretson', 'BOLA-PRIVATE-NOTICE', 'FINANCE-SECRET', 'DECISION-SECRET', 'DDOC-SECRET', 'DOC-SECRET', 'REMOVAL-REASON-SECRET', 'TFN-CERT-9001',
    ];

    foreach (secReadEndpoints($ids['post']) as $path) {
        $response = $this->getJson(SEC.$path);
        expect($response->status())->toBeIn([200, 409], "GET {$path} answered {$response->status()}");

        $body = (string) $response->getContent();

        foreach ($theirs as $needle) {
            expect(str_contains($body, $needle))->toBeFalse("GET {$path} leaked {$needle}");
        }

        expect(array_intersect(secKeys($response->json()), $forbiddenKeys))->toBe([], "GET {$path} returned an internal key");
    }
});

test('their classroom posts show a first name and last initial only, and the leaderboard shows no ids', function (): void {
    $ids = secSeedTheirData();
    Sanctum::actingAs($this->ada);

    $posts = $this->getJson(SEC.'/classroom/posts')->assertOk()->json('data');
    $names = collect($posts)->flatMap(fn (array $p) => [$p['author']['name'], ...collect($p['replies'] ?? [])->pluck('author.name')])->unique()->values()->all();

    expect($names)->toContain('Bola S.')->and(json_encode($posts))->not->toContain($this->bola->id);

    $board = $this->getJson(SEC.'/leaderboard')->assertOk()->json('data');
    expect(json_encode($board))->not->toContain($this->bola->id)->not->toContain($this->bolaEnrolment->id)->not->toContain('@')
        ->and($ids['post'])->not->toBeEmpty();
});

test('their records are the same 404 as a missing one', function (): void {
    secSeedTheirData();
    $certificate = Certificate::query()->where('number', 'TFN-CERT-9001')->firstOrFail();
    $application = Application::query()->where('email', $this->bola->email)->firstOrFail();
    $note = $this->bola->notifications()->firstOrFail();
    Sanctum::actingAs($this->ada);

    foreach ([
        ['getJson', "/certificates/{$certificate->id}"],
        ['getJson', "/applications/{$application->reference}"],
        ['getJson', "/scholarship-applications/{$application->reference}"],
        ['postJson', "/notifications/{$note->id}/read"],
        ['getJson', '/classroom/posts/'.Str::uuid()],
    ] as [$method, $path]) {
        $theirs = $this->{$method}(SEC.$path);
        $missing = $this->{$method}(SEC.preg_replace('/[0-9a-f-]{36}|TFN-[A-Z0-9-]+/i', (string) Str::uuid(), $path));

        expect($theirs->status())->toBe(404, "{$path} should be 404")->and($missing->status())->toBe(404);
    }
});

// ── signed URLs only for files ──────────────────────────────────────────────

test('every file link a student response carries is signed and no storage path is exposed', function (): void {
    $ids = secSeedTheirData();
    Sanctum::actingAs($this->ada);

    foreach (secReadEndpoints($ids['post']) as $path) {
        foreach (secStrings($this->getJson(SEC.$path)->json('data')) as $text) {
            // Only `data` is scanned: the paginator's own `links` and `meta` point at the API, not at a file.
            if (str_contains($text, '/api/v1/student/')) {
                expect(str_contains($text, 'signature='))->toBeTrue("{$path} carries an unsigned link: {$text}");
            }

            expect(preg_match('#(^|/)(private|storage/app)/#', $text))->toBe(0, "{$path} exposes a storage path: {$text}");
        }
    }
});

test('only the signed routes answer without a token, and each is signed or secret-keyed and throttled', function (): void {
    $open = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/student/') && ! in_array('auth:sanctum', $route->gatherMiddleware(), true));

    expect($open->map(fn ($route) => $route->getName())->sort()->values()->all())->toBe([
        'student.signed.certificates.pdf', 'student.signed.classroom.attachment', 'student.signed.learn.file', 'student.signed.schedule.feed',
    ]);

    foreach ($open as $route) {
        $middleware = $route->gatherMiddleware();
        // Files need a signature; the calendar feed (no file) is keyed by a 256-bit secret kept only as a hash.
        $guard = $route->getName() === 'student.signed.schedule.feed' ? 'throttle:student-feed' : 'signed';

        expect($middleware)->toContain($guard)->and(collect($middleware)->contains(fn ($m) => str_starts_with((string) $m, 'throttle:')))->toBeTrue();
    }
});

// ── rate limits ─────────────────────────────────────────────────────────────

test('posting, paying and applying a code are rate limited per learner', function (): void {
    Sanctum::actingAs($this->ada);
    $limited = [
        'student.classroom.posts.store' => 'throttle:student-classroom-post',
        'student.classroom.posts.replies.store' => 'throttle:student-classroom-post',
        'student.applications.payments.store' => 'throttle:student-payments',
        'student.applications.code.apply' => 'throttle:student-payments',
        'student.applications.code.remove' => 'throttle:student-payments',
        'student.applications.renew-hold' => 'throttle:student-payments',
        'student.payments.transfer-made' => 'throttle:student-payments',
        'student.payments.cancel' => 'throttle:student-payments',
    ];

    foreach ($limited as $name => $throttle) {
        expect(in_array($throttle, Route::getRoutes()->getByName($name)->gatherMiddleware(), true))->toBeTrue("{$name} is not limited");
    }

    // Refused requests count too, so guessing codes against an application is slowed as well.
    $statuses = collect(range(1, 12))->map(fn () => $this->putJson(SEC.'/applications/TFN-NOPE-0001/code', ['code' => 'GUESS'])->status());

    expect($statuses->take(10)->unique()->all())->toBe([404])->and($statuses->slice(10)->unique()->values()->all())->toBe([429]);

    // A different learner is not slowed by this one.
    Sanctum::actingAs($this->bola);
    $this->putJson(SEC.'/applications/TFN-NOPE-0001/code', ['code' => 'GUESS'])->assertNotFound();
});

// ── mass assignment ─────────────────────────────────────────────────────────

test('every model added or extended for students has an explicit fillable list', function (string $model): void {
    $class = "App\\Models\\{$model}";
    /** @var Model $instance */
    $instance = new $class;

    expect($instance->getFillable())->not->toBeEmpty("{$model} has no \$fillable")
        ->and($instance->getGuarded())->not->toBe([], "{$model} uses \$guarded = []")
        ->and($instance->getFillable())->not->toContain('id')->not->toContain('created_at')->not->toContain('updated_at')
        ->and(array_intersect($instance->getFillable(), ['password', 'remember_token', 'is_active', 'must_change_password']))->toBe([]);
})->with([
    'ApplicationCode', 'StudentProfile', 'WaitlistEntry', 'AptitudeAttempt', 'AptitudeAttemptAnswer', 'AptitudeQuestion', 'AssignmentSubmission',
    'CalendarFeedToken', 'ItemCompletion', 'ModuleItem', 'PointAward', 'QuizAttempt', 'QuizAttemptAnswer', 'QuizQuestion', 'StudentStreak',
    'Enrolment', 'ClassroomPost', 'ClassroomLike', 'LevelModule',
]);

test('no student or applicant code hands the raw request to a model', function (): void {
    $folders = [
        app_path('Http/Controllers/Api/V1/Student'), app_path('Http/Controllers/Api/V1/Applicant'), app_path('Actions/Student'),
        app_path('Actions/Applicant'), app_path('Http/Requests/Student'), app_path('Http/Requests/Applicant'),
    ];
    $bad = [];

    foreach ($folders as $folder) {
        if (! is_dir($folder)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (preg_match('/(->(create|update|fill|forceFill|firstOrCreate|updateOrCreate|insert)\(\s*\$request->(all|input|post|query)\(\)|\$request->all\(\)|->fill\(\$request)/', $source) === 1) {
                $bad[] = $file->getPathname();
            }
        }
    }

    expect($bad)->toBe([]);
});
