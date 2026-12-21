<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\NotificationTemplate;
use App\Models\Programme;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\AssignmentGradedNotification;
use App\Notifications\CohortAllocationConfirmedNotification;
use App\Notifications\StudentNoticeNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

const NTF = '/api/v1/student/notifications';

beforeEach(function (): void {
    seedRolesAndPermissions();

    $this->programme = Programme::factory()->create();
    $this->cohort = Cohort::factory()->create(['programme_id' => $this->programme->id, 'name' => 'Cohort A']);
    $this->student = userWithRole('student', ['email' => 'ada@gmail.com', 'name' => 'Ada Obi']);
    $this->enrolment = ntfEnrolment($this->student, $this->cohort);
    Sanctum::actingAs($this->student);
});

function ntfEnrolment(User $user, Cohort $cohort, EnrolmentStatus $status = EnrolmentStatus::Active): Enrolment
{
    $app = Application::factory()->create(['programme_id' => $cohort->programme_id, 'email' => $user->email, 'status' => ApplicationStatus::Enrolled]);

    return Enrolment::factory()->create([
        'application_id' => $app->id, 'programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id, 'user_id' => $user->id,
        'status' => $status, 'activated_at' => now()->subDay(),
    ]);
}

/**
 * @param  array<string, mixed>  $data
 */
function ntfNotice(User $user, string $type, array $data, ?string $readAt = null): DatabaseNotification
{
    return $user->notifications()->create([
        'id' => (string) Str::uuid(), 'type' => $type, 'data' => $data, 'read_at' => $readAt,
    ]);
}

function ntfCount(User $user, ?string $type = null): int
{
    return DatabaseNotification::query()
        ->where('notifiable_id', $user->getKey())
        ->when($type !== null, fn ($q) => $q->where('type', $type))
        ->count();
}

function ntfAdmin(): User
{
    $admin = userWithRole('super-admin');
    Sanctum::actingAs($admin);

    return $admin;
}

// ── the list ────────────────────────────────────────────────────────────────

test('my notifications list is mine only, newest first, with an unread count and a fixed shape', function (): void {
    $other = userWithRole('student');
    ntfNotice($other, StudentNoticeNotification::ANNOUNCEMENT, ['category' => 'announcement', 'title' => 'Theirs', 'body' => 'secret']);
    $old = ntfNotice($this->student, StudentNoticeNotification::ANNOUNCEMENT, ['category' => 'announcement', 'title' => 'Old', 'body' => 'b'], now()->toDateTimeString());
    $old->forceFill(['created_at' => now()->subDay()])->save();
    ntfNotice($this->student, AssignmentGradedNotification::class, ['title' => 'Assignment graded', 'body' => 'Graded.', 'item_id' => $itemId = (string) Str::uuid(), 'submission_id' => (string) Str::uuid()]);

    $json = $this->getJson(NTF)->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('unread_count', 1)
        ->assertJsonPath('data.0.category', 'grade')
        ->assertJsonPath('data.0.link', ['kind' => 'item', 'id' => $itemId])
        ->assertJsonPath('data.0.read', false)
        ->assertJsonPath('data.1.read', true);

    // A fixed set of keys: the stored payload, ids of other records and the notifiable are never returned.
    expect(array_keys($json->json('data.0')))->toBe(['id', 'category', 'title', 'body', 'link', 'read', 'read_at', 'created_at'])
        ->and(json_encode($json->json()))->not->toContain('Theirs')->not->toContain('submission_id')->not->toContain('notifiable');
});

test('categories are derived from the type and a type nobody listed is a message', function (): void {
    ntfNotice($this->student, 'template.payment_receipt', ['title' => 'Paid', 'body' => 'b']);
    ntfNotice($this->student, 'template.cohort_allocated', ['title' => 'Placed', 'body' => 'b']);
    ntfNotice($this->student, 'template.certificate_issued', ['title' => 'Cert', 'body' => 'b']);
    ntfNotice($this->student, 'template.open_day', ['title' => 'Custom', 'body' => 'b']);
    ntfNotice($this->student, StudentNoticeNotification::SESSION_CANCELLED, ['category' => 'session', 'title' => 'Cancelled', 'body' => 'b', 'link' => null]);

    $byCategory = fn (string $category): array => collect($this->getJson(NTF.'?filter[category]='.$category)->assertOk()->json('data'))->pluck('title')->all();

    expect($byCategory('payment'))->toBe(['Paid'])
        ->and($byCategory('allocation'))->toBe(['Placed'])
        ->and($byCategory('certificate'))->toBe(['Cert'])
        ->and($byCategory('session'))->toBe(['Cancelled'])
        ->and($byCategory('message'))->toBe(['Custom'])
        ->and($byCategory('grade'))->toBe([]);
});

test('the notification list searches, filters, sorts, paginates and refuses what is not listed', function (): void {
    foreach (range(1, 5) as $i) {
        ntfNotice($this->student, StudentNoticeNotification::ANNOUNCEMENT, ['category' => 'announcement', 'title' => "Notice {$i}", 'body' => 'b'], $i <= 2 ? now()->toDateTimeString() : null)
            ->forceFill(['created_at' => now()->subMinutes(10 - $i)])->save();
    }

    $titles = fn (string $query): array => collect($this->getJson(NTF.$query)->assertOk()->json('data'))->pluck('title')->all();

    expect($titles('?q=Notice 3'))->toBe(['Notice 3'])
        ->and($titles('?filter[read]=true'))->toHaveCount(2)
        ->and($titles('?filter[read]=false'))->toHaveCount(3)
        ->and($titles('?sort=created_at'))->toBe(['Notice 1', 'Notice 2', 'Notice 3', 'Notice 4', 'Notice 5'])
        ->and($titles('?sort=-created_at'))->toBe(['Notice 5', 'Notice 4', 'Notice 3', 'Notice 2', 'Notice 1'])
        ->and($titles('?per_page=2&page=3'))->toHaveCount(1);

    $this->getJson(NTF.'?per_page=2')->assertJsonPath('meta.per_page', 2)->assertJsonPath('meta.total', 5);
    $this->getJson(NTF.'?per_page=101')->assertUnprocessable();
    $this->getJson(NTF.'?sort=title')->assertUnprocessable();
    $this->getJson(NTF.'?filter[type]=x')->assertUnprocessable();
    $this->getJson(NTF.'?filter[category]=nope')->assertUnprocessable();
    $this->getJson(NTF.'?filter[read]=maybe')->assertUnprocessable();
});

test('the unread count is mine only and follows read state', function (): void {
    ntfNotice(userWithRole('student'), StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'x', 'body' => 'y']);
    ntfNotice($this->student, StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'a', 'body' => 'b']);
    $second = ntfNotice($this->student, StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'c', 'body' => 'd']);

    $this->getJson(NTF.'/unread-count')->assertOk()->assertJsonPath('data.unread_count', 2);

    $this->postJson(NTF."/{$second->id}/read")->assertOk();
    $this->getJson(NTF.'/unread-count')->assertJsonPath('data.unread_count', 1);
});

// ── reading ─────────────────────────────────────────────────────────────────

test('marking one notification read is idempotent and keeps the first read time', function (): void {
    $notice = ntfNotice($this->student, StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'a', 'body' => 'b']);

    $this->travelTo(now()->addMinute());
    $first = $this->postJson(NTF."/{$notice->id}/read")->assertOk()->assertJsonPath('data.read', true)->json('data.read_at');

    $this->travelTo(now()->addHour());
    $this->postJson(NTF."/{$notice->id}/read")->assertOk()->assertJsonPath('data.read_at', $first);
});

test('read-all marks only my unread notifications', function (): void {
    $other = userWithRole('student');
    $theirs = ntfNotice($other, StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'x', 'body' => 'y']);
    ntfNotice($this->student, StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'a', 'body' => 'b']);
    ntfNotice($this->student, StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'c', 'body' => 'd']);

    $this->postJson(NTF.'/read-all')->assertOk()->assertJsonPath('data.marked', 2)->assertJsonPath('data.unread_count', 0);
    $this->postJson(NTF.'/read-all')->assertOk()->assertJsonPath('data.marked', 0);

    expect($theirs->fresh()->read_at)->toBeNull();
});

test('someone else notification is the same 404 as a missing one on every route with an id', function (): void {
    $other = userWithRole('student');
    $theirs = ntfNotice($other, StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'x', 'body' => 'y']);

    $missing = $this->postJson(NTF.'/'.Str::uuid().'/read');
    $foreign = $this->postJson(NTF."/{$theirs->id}/read");

    $missing->assertNotFound();
    $foreign->assertNotFound();
    expect($foreign->json())->toBe($missing->json())
        ->and($theirs->fresh()->read_at)->toBeNull();
    $this->postJson(NTF.'/not-a-uuid/read')->assertNotFound();
});

test('reading a notification is not audited', function (): void {
    $notice = ntfNotice($this->student, StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'a', 'body' => 'b']);
    $before = DB::table('audit_logs')->count();

    $this->postJson(NTF."/{$notice->id}/read")->assertOk();
    $this->postJson(NTF.'/read-all')->assertOk();

    expect(DB::table('audit_logs')->count())->toBe($before);
});

// ── access ──────────────────────────────────────────────────────────────────

test('notification routes need a login, the student pass and their own permission', function (): void {
    $notice = ntfNotice($this->student, StudentNoticeNotification::ANNOUNCEMENT, ['title' => 'a', 'body' => 'b']);
    $routes = [['getJson', NTF], ['getJson', NTF.'/unread-count'], ['postJson', NTF.'/read-all'], ['postJson', NTF."/{$notice->id}/read"]];

    app('auth')->forgetGuards();
    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertUnauthorized();
    }

    $staff = userWithRole('admissions-officer');
    Sanctum::actingAs($staff);
    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertForbidden();
    }

    $role = Role::query()->where('name', 'student')->firstOrFail();
    Sanctum::actingAs(userWithRole('student'));

    $role->revokePermissionTo('student-notifications.update');
    $this->getJson(NTF)->assertOk();
    $this->postJson(NTF.'/read-all')->assertForbidden();

    $role->revokePermissionTo('student-notifications.view');
    $this->getJson(NTF)->assertForbidden();
    $this->getJson(NTF.'/unread-count')->assertForbidden();
});

test('a deactivated student or one who must change the password is refused', function (): void {
    $this->student->forceFill(['must_change_password' => true])->save();
    $this->getJson(NTF)->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');

    $this->student->forceFill(['must_change_password' => false, 'is_active' => false])->save();
    $this->getJson(NTF)->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');
});

// ── events: grade, payment, allocation, certificate (existing hooks) ────────

test('a graded assignment shows in the list as a grade and carries no score', function (): void {
    $this->student->notify(new AssignmentGradedNotification((string) Str::uuid(), 'Build a page', (string) Str::uuid()));

    $row = $this->getJson(NTF)->assertOk()->json('data.0');

    expect($row['category'])->toBe('grade')
        ->and($row['body'])->toContain('Build a page')
        ->and(json_encode($row))->not->toContain('score')->not->toContain('feedback');
});

test('cohort allocation reaches the learner in app by default and respects their switch', function (): void {
    $cohort = Cohort::factory()->create(['name' => 'Cohort 7']);
    $app = Application::factory()->create(['email' => $this->student->email, 'cohort_id' => $cohort->id]);

    expect(NotificationTemplate::query()->where('key', 'cohort_allocated')->firstOrFail()->channels['in_app'])->toBeTrue();

    $this->student->notify(new CohortAllocationConfirmedNotification($app, $cohort));
    $this->getJson(NTF.'?filter[category]=allocation')->assertOk()->assertJsonCount(1, 'data');

    StudentProfile::forUser($this->student)->fill(['notify_in_app' => false])->save();
    $this->student->notify(new CohortAllocationConfirmedNotification($app, $cohort));
    $this->getJson(NTF.'?filter[category]=allocation')->assertJsonCount(1, 'data');
});

test('the in-app default is on for payment, allocation and certificate messages only', function (): void {
    $on = NotificationTemplate::query()->whereIn('key', ['payment_receipt', 'cohort_allocated', 'certificate_issued'])->get();
    $off = NotificationTemplate::query()->whereNotIn('key', ['payment_receipt', 'cohort_allocated', 'certificate_issued'])->get();

    expect($on)->toHaveCount(3)->and($on->every(fn ($t) => $t->channels['in_app'] === true))->toBeTrue()
        ->and($off->every(fn ($t) => $t->channels['in_app'] === false))->toBeTrue();
});

test('the data migration leaves a template staff already set up alone', function (): void {
    $template = NotificationTemplate::query()->where('key', 'payment_receipt')->firstOrFail();
    $template->update(['channels' => ['email' => false, 'whatsapp' => true, 'in_app' => false]]);

    $migration = require base_path('database/migrations/2026_12_24_100100_enable_in_app_for_student_templates.php');
    $migration->up();

    expect($template->fresh()->channels)->toBe(['email' => false, 'whatsapp' => true, 'in_app' => false]);

    $template->update(['channels' => ['email' => true, 'whatsapp' => false, 'in_app' => false]]);
    $migration->up();
    expect($template->fresh()->channels)->toBe(['email' => true, 'whatsapp' => false, 'in_app' => true]);

    $migration->down();
    expect($template->fresh()->channels['in_app'])->toBeFalse();
});

// ── events: announcements and sessions (new hooks) ──────────────────────────

test('a staff announcement notifies the cohort active learners only', function (): void {
    $classmate = userWithRole('student');
    ntfEnrolment($classmate, $this->cohort);
    $optedOut = userWithRole('student');
    ntfEnrolment($optedOut, $this->cohort);
    StudentProfile::forUser($optedOut)->fill(['notify_in_app' => false])->save();
    $withdrawn = userWithRole('student');
    ntfEnrolment($withdrawn, $this->cohort, EnrolmentStatus::Withdrawn);
    $completed = userWithRole('student');
    ntfEnrolment($completed, $this->cohort, EnrolmentStatus::Completed);
    $closed = userWithRole('student', ['is_active' => false]);
    ntfEnrolment($closed, $this->cohort);
    $elsewhere = userWithRole('student');
    ntfEnrolment($elsewhere, Cohort::factory()->create(['programme_id' => $this->programme->id]));

    ntfAdmin();
    $this->postJson("/api/v1/admin/cohorts/{$this->cohort->id}/classroom/posts", ['type' => 'announcement', 'body' => 'Bring your laptops'])->assertCreated();

    $type = StudentNoticeNotification::ANNOUNCEMENT;
    expect(ntfCount($this->student, $type))->toBe(1)
        ->and(ntfCount($classmate, $type))->toBe(1)
        ->and(ntfCount($optedOut, $type))->toBe(0)
        ->and(ntfCount($withdrawn, $type))->toBe(0)
        ->and(ntfCount($completed, $type))->toBe(0)
        ->and(ntfCount($closed, $type))->toBe(0)
        ->and(ntfCount($elsewhere, $type))->toBe(0);

    Sanctum::actingAs($this->student);
    $row = $this->getJson(NTF)->assertOk()->json('data.0');

    // The notice says an announcement exists; it does not copy the post text.
    expect($row['category'])->toBe('announcement')
        ->and($row['link']['kind'])->toBe('classroom_post')
        ->and(json_encode($row))->not->toContain('laptops');
});

test('discussions, replies and student posts do not notify the cohort', function (): void {
    $classmate = userWithRole('student');
    ntfEnrolment($classmate, $this->cohort);

    ntfAdmin();
    $url = "/api/v1/admin/cohorts/{$this->cohort->id}/classroom/posts";
    $this->postJson($url, ['type' => 'discussion', 'body' => 'Talk about it'])->assertCreated();
    $announcement = ClassroomPost::factory()->create(['cohort_id' => $this->cohort->id, 'type' => 'announcement', 'posted_as_admin' => true]);
    DatabaseNotification::query()->delete();

    // A student-authored post (never an announcement) and a reply under a staff announcement send nothing.
    ClassroomPost::factory()->create(['cohort_id' => $this->cohort->id, 'type' => 'announcement', 'posted_as_admin' => false, 'author_id' => $classmate->id]);
    ClassroomPost::factory()->create(['cohort_id' => $this->cohort->id, 'type' => 'discussion', 'posted_as_admin' => true, 'parent_id' => $announcement->id]);

    expect(DatabaseNotification::query()->count())->toBe(0);
});

test('scheduling, rescheduling and cancelling a session notify the cohort', function (): void {
    $start = now()->addDays(3)->startOfHour();
    ntfAdmin();
    $base = "/api/v1/admin/cohorts/{$this->cohort->id}/sessions";

    $id = $this->postJson($base, [
        'title' => 'Intro to HTML', 'starts_at' => $start->toIso8601String(), 'ends_at' => $start->copy()->addHours(2)->toIso8601String(),
        'mode' => 'in_person', 'location' => 'Lagos hub',
    ])->assertCreated()->json('data.id');

    expect(ntfCount($this->student, StudentNoticeNotification::SESSION_SCHEDULED))->toBe(1);

    // A title-only edit and a link-only edit say nothing new about when or where.
    $this->patchJson("{$base}/{$id}", ['title' => 'Intro to HTML 101'])->assertOk();
    expect(ntfCount($this->student, StudentNoticeNotification::SESSION_CHANGED))->toBe(0);

    $this->patchJson("{$base}/{$id}", ['starts_at' => $start->copy()->addDay()->toIso8601String(), 'ends_at' => $start->copy()->addDay()->addHours(2)->toIso8601String()])->assertOk();
    expect(ntfCount($this->student, StudentNoticeNotification::SESSION_CHANGED))->toBe(1);

    $this->deleteJson("{$base}/{$id}")->assertNoContent();
    expect(ntfCount($this->student, StudentNoticeNotification::SESSION_CANCELLED))->toBe(1);

    Sanctum::actingAs($this->student);
    $rows = collect($this->getJson(NTF.'?filter[category]=session')->assertOk()->json('data'));

    expect($rows)->toHaveCount(3)
        ->and($rows->pluck('title')->sort()->values()->all())->toBe(['Class cancelled', 'Class scheduled', 'Class updated'])
        // A cancelled class has nothing left to open.
        ->and($rows->firstWhere('title', 'Class cancelled')['link'])->toBeNull();
});

test('a session that has already ended notifies nobody', function (): void {
    ClassSession::factory()->create(['cohort_id' => $this->cohort->id, 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHours(2)]);
    $past = ClassSession::factory()->create(['cohort_id' => $this->cohort->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHours(2)]);
    $past->update(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHours(2)]);
    $past->delete();

    expect(ntfCount($this->student))->toBe(0);
});

test('a session notice reaches only learners of that cohort and never carries the meeting link', function (): void {
    $elsewhere = userWithRole('student');
    ntfEnrolment($elsewhere, Cohort::factory()->create(['programme_id' => $this->programme->id]));

    $session = ClassSession::factory()->create([
        'cohort_id' => $this->cohort->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(2),
        'mode' => 'online', 'location' => null, 'link' => 'https://meet.example.com/very-secret-room',
    ]);

    expect(ntfCount($this->student, StudentNoticeNotification::SESSION_SCHEDULED))->toBe(1)
        ->and(ntfCount($elsewhere))->toBe(0);

    $this->getJson(NTF)->assertOk();
    expect(json_encode($this->getJson(NTF)->json()))->not->toContain('very-secret-room')->and($session->exists)->toBeTrue();
});

test('a failure while notifying never stops staff from saving', function (): void {
    // An unknown queue connection makes dispatching throw: the session must still be saved.
    config(['queue.default' => 'nowhere']);

    $session = ClassSession::factory()->create(['cohort_id' => $this->cohort->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(2)]);

    expect($session->exists)->toBeTrue()->and(ClassSession::query()->whereKey($session->id)->exists())->toBeTrue();
});

test('notifying a cohort uses a fixed number of queries however many learners there are', function (): void {
    foreach (range(1, 12) as $ignored) {
        ntfEnrolment(userWithRole('student'), $this->cohort);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    ClassSession::factory()->create(['cohort_id' => $this->cohort->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(2)]);
    $queries = count(DB::getQueryLog());

    // 13 learners got a notice, and the work does not grow a query per learner for the opt-out check.
    expect(ntfCount($this->student, StudentNoticeNotification::SESSION_SCHEDULED))->toBe(1)
        ->and(DatabaseNotification::query()->count())->toBe(13)
        ->and($queries)->toBeLessThan(30);
});
