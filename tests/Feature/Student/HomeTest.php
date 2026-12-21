<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\ClassroomPostType;
use App\Enums\EnrolmentStatus;
use App\Enums\FacilitatorRole;
use App\Models\Application;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\CohortFacilitator;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Notification::fake();
    seedRolesAndPermissions();
    $this->student = userWithRole('student', ['email' => 'ada@gmail.com', 'name' => 'Ada Obi']);
    $this->programme = Programme::factory()->create(['tools_text' => 'Laptop, VS Code.', 'need_to_know' => 'Basic computer skills.']);
});

/**
 * @param  array<string, mixed>  $application
 */
function homeEnrolment(User $user, EnrolmentStatus $status, ?Cohort $cohort = null, ?Programme $programme = null, array $application = []): Enrolment
{
    $programme ??= test()->programme;

    $app = Application::factory()->create([
        'programme_id' => $programme->id,
        'email' => $user->email,
        'status' => ApplicationStatus::Enrolled,
        ...$application,
    ]);

    return Enrolment::factory()->create([
        'application_id' => $app->id,
        'programme_id' => $programme->id,
        'cohort_id' => $cohort?->id,
        'user_id' => $user->id,
        'status' => $status,
        'activated_at' => $status === EnrolmentStatus::Active || $status === EnrolmentStatus::Completed ? now()->subDays(3) : null,
    ]);
}

function homeCohort(?Programme $programme = null): Cohort
{
    return Cohort::factory()->create(['programme_id' => ($programme ?? test()->programme)->id]);
}

/* ---- state ---- */

test('a student with nothing yet is in the none state', function (): void {
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.state', 'none')
        ->assertJsonPath('data.must_change_password', false)
        ->assertJsonPath('data.enrolments', [])
        ->assertJsonPath('data.waiting', null);
});

test('a required password change is reported by the state endpoint and blocks the rest', function (): void {
    $this->student->forceFill(['must_change_password' => true])->save();
    homeEnrolment($this->student, EnrolmentStatus::Active, homeCohort());
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.state', 'password_change_required')
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonPath('data.enrolments', [])
        ->assertJsonPath('data.waiting', null);

    $this->getJson('/api/v1/student/dashboard')->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    $this->getJson('/api/v1/student/profile')->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
});

test('an unpaid application with no enrolment is awaiting payment, with the waiting payload', function (): void {
    config(['tfn.mailboxes.contact' => 'help@tfn.test', 'tfn.whatsapp_number' => '2348000000000']);
    $application = Application::factory()->create([
        'programme_id' => $this->programme->id,
        'email' => 'ada@gmail.com',
        'status' => ApplicationStatus::AwaitingPayment,
    ]);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.state', 'awaiting_payment')
        ->assertJsonPath('data.waiting.application_reference', $application->reference)
        ->assertJsonPath('data.waiting.programme.id', $this->programme->id)
        ->assertJsonPath('data.waiting.tools_text', 'Laptop, VS Code.')
        ->assertJsonPath('data.waiting.requirements', 'Basic computer skills.')
        ->assertJsonPath('data.waiting.support.email', 'help@tfn.test')
        ->assertJsonPath('data.waiting.support.whatsapp', '2348000000000')
        ->assertJsonPath('data.waiting.support.phone', null);
});

test('closed applications do not make a student a waiting applicant', function (): void {
    foreach ([ApplicationStatus::Rejected, ApplicationStatus::Expired, ApplicationStatus::Withdrawn, ApplicationStatus::Draft] as $status) {
        Application::factory()->create(['programme_id' => $this->programme->id, 'email' => 'ada@gmail.com', 'status' => $status]);
    }
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertOk()->assertJsonPath('data.state', 'none');
});

test('an unpaid enrolment is awaiting payment', function (): void {
    $enrolment = homeEnrolment($this->student, EnrolmentStatus::AwaitingPayment, null, null, ['status' => ApplicationStatus::AwaitingPayment]);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.state', 'awaiting_payment')
        ->assertJsonPath('data.waiting.application_reference', $enrolment->application->reference)
        ->assertJsonPath('data.enrolments.0.status', 'awaiting_payment');
});

test('a paid enrolment with no cohort is awaiting allocation', function (): void {
    homeEnrolment($this->student, EnrolmentStatus::Paid);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.state', 'awaiting_allocation')
        ->assertJsonPath('data.waiting.programme.name', $this->programme->name)
        ->assertJsonPath('data.waiting.tools_text', 'Laptop, VS Code.');
});

test('an active enrolment is the active state, with no waiting block', function (): void {
    $cohort = homeCohort();
    $enrolment = homeEnrolment($this->student, EnrolmentStatus::Active, $cohort);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.state', 'active')
        ->assertJsonPath('data.waiting', null)
        ->assertJsonPath('data.enrolments.0.id', $enrolment->id)
        ->assertJsonPath('data.enrolments.0.is_current', true)
        ->assertJsonPath('data.enrolments.0.cohort.id', $cohort->id)
        ->assertJsonPath('data.enrolments.0.programme.slug', $this->programme->slug);
});

test('only completed enrolments is the completed state', function (): void {
    homeEnrolment($this->student, EnrolmentStatus::Completed, homeCohort());
    homeEnrolment($this->student, EnrolmentStatus::Withdrawn);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.state', 'completed')
        ->assertJsonCount(1, 'data.enrolments')
        ->assertJsonPath('data.enrolments.0.is_current', true);
});

test('state follows the staff precedence with several enrolments and lists only my own', function (): void {
    $second = Programme::factory()->create();
    $active = homeEnrolment($this->student, EnrolmentStatus::Active, homeCohort());
    homeEnrolment($this->student, EnrolmentStatus::Completed, homeCohort($second), $second);
    homeEnrolment($this->student, EnrolmentStatus::AwaitingPayment, null, $second, ['status' => ApplicationStatus::AwaitingPayment]);

    $other = userWithRole('student', ['email' => 'bola@gmail.com']);
    homeEnrolment($other, EnrolmentStatus::Active, homeCohort());
    Sanctum::actingAs($this->student);

    $response = $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.state', 'active')
        ->assertJsonPath('data.waiting', null)
        ->assertJsonCount(3, 'data.enrolments')
        ->assertJsonPath('data.enrolments.0.id', $active->id);

    expect(collect($response->json('data.enrolments'))->where('is_current', true))->toHaveCount(1);
});

test('a waiting payload shows an application reference only to its owner', function (): void {
    $stranger = Application::factory()->create(['programme_id' => $this->programme->id, 'email' => 'someone@else.com', 'status' => ApplicationStatus::AwaitingPayment]);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.state', 'none')
        ->assertJsonMissing(['application_reference' => $stranger->reference]);
});

test('staff can change the support contact in settings', function (): void {
    homeEnrolment($this->student, EnrolmentStatus::Paid);

    actingAsRole('super-admin');
    $this->putJson('/api/v1/admin/settings', ['support' => ['email' => 'students@tfn.test', 'phone' => '08011112222', 'whatsapp' => null]])
        ->assertOk()
        ->assertJsonPath('data.support.email', 'students@tfn.test');
    $this->putJson('/api/v1/admin/settings', ['support' => ['email' => 'not-an-email']])->assertUnprocessable();

    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/student/state')->assertOk()
        ->assertJsonPath('data.waiting.support.email', 'students@tfn.test')
        ->assertJsonPath('data.waiting.support.phone', '08011112222')
        ->assertJsonPath('data.waiting.support.whatsapp', null);
});

/* ---- dashboard ---- */

test('a student with no cohort gets 409 with their state', function (): void {
    homeEnrolment($this->student, EnrolmentStatus::Paid);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/dashboard')->assertStatus(409)
        ->assertJsonPath('code', 'NO_ACTIVE_COHORT')
        ->assertJsonPath('state', 'awaiting_allocation');
});

test('the dashboard shows the cohort, the next three sessions, announcements, facilitators and completion', function (): void {
    $cohort = homeCohort();
    $enrolment = homeEnrolment($this->student, EnrolmentStatus::Active, $cohort);
    $otherCohort = homeCohort();

    // Sessions: one past, five future, one in another cohort.
    ClassSession::factory()->past()->create(['cohort_id' => $cohort->id, 'title' => 'Past']);
    foreach ([5, 2, 4, 1, 3] as $days) {
        ClassSession::factory()->create([
            'cohort_id' => $cohort->id,
            'title' => "In {$days} days",
            'starts_at' => now('UTC')->addDays($days),
            'ends_at' => now('UTC')->addDays($days)->addHours(2),
        ]);
    }
    ClassSession::factory()->create(['cohort_id' => $otherCohort->id, 'title' => 'Elsewhere', 'starts_at' => now('UTC')->addHour(), 'ends_at' => now('UTC')->addHours(3)]);

    // Announcements: newest unpinned, an older pinned one, a removed one, a reply, a discussion and another cohort's.
    $staff = userWithRole('admissions-officer', ['name' => 'Chidi Okafor']);
    $post = fn (array $attrs): ClassroomPost => ClassroomPost::factory()->create([
        'cohort_id' => $cohort->id,
        'author_id' => $staff->id,
        'type' => ClassroomPostType::Announcement,
        'posted_as_admin' => true,
        ...$attrs,
    ]);
    $post(['body' => 'Newest', 'created_at' => now()->subHour()]);
    $pinned = $post(['body' => 'Pinned and old', 'created_at' => now()->subDays(10), 'pinned_at' => now()->subDays(9)]);
    $post(['body' => 'Older', 'created_at' => now()->subDays(2)]);
    $post(['body' => 'Removed', 'removed_at' => now()]);
    $post(['body' => 'A reply', 'parent_id' => $pinned->id]);
    $post(['body' => 'Chat', 'type' => ClassroomPostType::Discussion]);
    ClassroomPost::factory()->create(['cohort_id' => $otherCohort->id, 'type' => ClassroomPostType::Announcement, 'body' => 'Other cohort']);

    // Facilitators: two active, one deactivated.
    $lead = userWithRole('instructor', ['name' => 'Ngozi Eze']);
    $mentor = userWithRole('instructor', ['name' => 'Tunde Bello']);
    $gone = userWithRole('instructor', ['name' => 'Gone Person', 'is_active' => false]);
    CohortFacilitator::query()->create(['cohort_id' => $cohort->id, 'user_id' => $lead->id, 'role' => FacilitatorRole::Lead]);
    CohortFacilitator::query()->create(['cohort_id' => $cohort->id, 'user_id' => $mentor->id, 'role' => FacilitatorRole::Mentor]);
    CohortFacilitator::query()->create(['cohort_id' => $cohort->id, 'user_id' => $gone->id, 'role' => FacilitatorRole::Assistant]);

    EnrolmentAssessment::query()->create(['enrolment_id' => $enrolment->id, 'completion_percent' => 42]);
    Sanctum::actingAs($this->student);

    $response = $this->getJson('/api/v1/student/dashboard')->assertOk()
        ->assertJsonPath('data.enrolment.id', $enrolment->id)
        ->assertJsonPath('data.cohort.id', $cohort->id)
        ->assertJsonPath('data.programme.id', $this->programme->id)
        ->assertJsonPath('data.completion_percent', 42)
        ->assertJsonCount(3, 'data.upcoming_sessions')
        ->assertJsonPath('data.upcoming_sessions.0.title', 'In 1 days')
        ->assertJsonPath('data.upcoming_sessions.2.title', 'In 3 days')
        ->assertJsonCount(2, 'data.announcements')
        ->assertJsonPath('data.announcements.0.body', 'Pinned and old')
        ->assertJsonPath('data.announcements.0.pinned', true)
        ->assertJsonPath('data.announcements.0.author', 'Chidi Okafor')
        ->assertJsonPath('data.announcements.1.body', 'Newest')
        ->assertJsonCount(2, 'data.facilitators')
        ->assertJsonPath('data.facilitators.0', ['name' => 'Ngozi Eze', 'role' => 'lead'])
        ->assertJsonPath('data.facilitators.1', ['name' => 'Tunde Bello', 'role' => 'mentor']);

    // Not built yet (or empty for this learner): present, so the shape never changes.
    foreach (['next_content_item'] as $later) {
        expect($response->json('data'))->toHaveKey($later)->and($response->json("data.{$later}"))->toBeNull();
    }

    // Built in the progress stage: points, streak and badges are filled in (zero, no streak, none earned yet).
    expect($response->json('data.points'))->toBe(['total' => 0])
        ->and($response->json('data.streak'))->toBe(['current' => 0, 'longest' => 0, 'last_activity_date' => null, 'active_today' => false])
        ->and(collect($response->json('data.badges'))->pluck('earned')->unique()->all())->toBe([false])
        ->and(collect($response->json('data.badges'))->pluck('key')->all())->toBe(['first-lesson', 'quiz-ace', 'week-streak', 'full-attendance', 'course-complete', 'certified', 'helpful']);

    // Built in the quiz stage: present, and empty when the course has no quizzes.
    expect($response->json('data.quizzes'))->toBe(['available' => [], 'in_progress' => []]);

    expect($response->json('data.server_time'))->toBeString();
    // No contact details of anyone.
    expect($response->getContent())->not->toContain('@');
});

test('completion is null until staff record it', function (): void {
    homeEnrolment($this->student, EnrolmentStatus::Active, homeCohort());
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/dashboard')->assertOk()->assertJsonPath('data.completion_percent', null);
});

test('a student who wrote an announcement is shown by first name and last initial', function (): void {
    $cohort = homeCohort();
    homeEnrolment($this->student, EnrolmentStatus::Active, $cohort);
    $writer = userWithRole('student', ['name' => 'Bola Adeyemi Johnson', 'email' => 'bola@gmail.com']);
    ClassroomPost::factory()->create([
        'cohort_id' => $cohort->id, 'author_id' => $writer->id, 'type' => ClassroomPostType::Announcement, 'posted_as_admin' => false,
    ]);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/dashboard')->assertOk()
        ->assertJsonPath('data.announcements.0.author', 'Bola J.')
        ->assertJsonPath('data.announcements.0.posted_by_staff', false);
});

test('with several enrolments the dashboard defaults to the active one and can be switched', function (): void {
    $second = Programme::factory()->create();
    $activeCohort = homeCohort();
    $doneCohort = homeCohort($second);
    homeEnrolment($this->student, EnrolmentStatus::Completed, $doneCohort, $second);
    homeEnrolment($this->student, EnrolmentStatus::Active, $activeCohort);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/dashboard')->assertOk()->assertJsonPath('data.cohort.id', $activeCohort->id);
    $this->getJson('/api/v1/student/dashboard?cohort_id='.$doneCohort->id)->assertOk()
        ->assertJsonPath('data.cohort.id', $doneCohort->id)
        ->assertJsonPath('data.enrolment.status', 'completed');
});

test('a completed student can read the dashboard of the finished cohort', function (): void {
    $cohort = homeCohort();
    homeEnrolment($this->student, EnrolmentStatus::Completed, $cohort);
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/dashboard')->assertOk()->assertJsonPath('data.cohort.id', $cohort->id);
});

test('IDOR: a cohort I am not in, or only hold an unpaid place in, is a plain 404', function (): void {
    $mine = homeCohort();
    homeEnrolment($this->student, EnrolmentStatus::Active, $mine);

    $theirs = homeCohort();
    $other = userWithRole('student', ['email' => 'bola@gmail.com']);
    homeEnrolment($other, EnrolmentStatus::Active, $theirs);

    $unpaid = homeCohort();
    homeEnrolment($this->student, EnrolmentStatus::AwaitingPayment, $unpaid, null, ['status' => ApplicationStatus::AwaitingPayment]);

    $withdrawn = homeCohort();
    homeEnrolment($this->student, EnrolmentStatus::Withdrawn, $withdrawn);

    Sanctum::actingAs($this->student);

    $missing = $this->getJson('/api/v1/student/dashboard?cohort_id='.fake()->uuid())->assertNotFound()->json();
    foreach ([$theirs, $unpaid, $withdrawn] as $cohort) {
        $this->getJson('/api/v1/student/dashboard?cohort_id='.$cohort->id)->assertNotFound()->assertExactJson($missing);
    }
    $this->getJson('/api/v1/student/dashboard?cohort_id=not-a-uuid')->assertUnprocessable();
});

test('IDOR: the other student never sees my data and mine never leaks into theirs', function (): void {
    $cohort = homeCohort();
    homeEnrolment($this->student, EnrolmentStatus::Active, $cohort);
    $other = userWithRole('student', ['email' => 'bola@gmail.com']);

    Sanctum::actingAs($other);
    $this->getJson('/api/v1/student/state')->assertOk()->assertJsonPath('data.state', 'none')->assertJsonPath('data.enrolments', []);
    $this->getJson('/api/v1/student/dashboard')->assertStatus(409);
});

/* ---- access ---- */

test('only signed-in students may call these endpoints', function (): void {
    foreach (['/api/v1/student/state', '/api/v1/student/dashboard'] as $url) {
        $this->getJson($url)->assertUnauthorized();
    }

    foreach (['instructor', 'admissions-officer'] as $role) {
        Sanctum::actingAs(userWithRole($role));
        $this->getJson('/api/v1/student/state')->assertForbidden();
        $this->getJson('/api/v1/student/dashboard')->assertForbidden();
    }
});

test('a deactivated student gets 403 on both endpoints', function (): void {
    $this->student->forceFill(['is_active' => false])->save();
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/student/state')->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');
    $this->getJson('/api/v1/student/dashboard')->assertForbidden();
});

test('the student role holds the dashboard permission and admin routes stay closed to it', function (): void {
    expect($this->student->can('student-dashboard.view'))->toBeTrue()
        ->and($this->student->can('admin.access'))->toBeFalse();
});

/* ---- queries ---- */

/** Counts the queries one request makes. */
function homeQueries(string $url): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->getJson($url)->assertSuccessful();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

test('the dashboard makes the same number of queries however much data there is', function (): void {
    $cohort = homeCohort();
    homeEnrolment($this->student, EnrolmentStatus::Active, $cohort);
    $staff = userWithRole('admissions-officer');
    Sanctum::actingAs($this->student);

    ClassSession::factory()->create(['cohort_id' => $cohort->id]);
    ClassroomPost::factory()->create(['cohort_id' => $cohort->id, 'author_id' => $staff->id, 'type' => ClassroomPostType::Announcement, 'posted_as_admin' => true]);
    $lead = userWithRole('instructor');
    CohortFacilitator::query()->create(['cohort_id' => $cohort->id, 'user_id' => $lead->id, 'role' => FacilitatorRole::Lead]);
    homeQueries('/api/v1/student/dashboard'); // warm permission and role caches
    $small = homeQueries('/api/v1/student/dashboard');

    for ($i = 0; $i < 6; $i++) {
        ClassSession::factory()->create(['cohort_id' => $cohort->id, 'starts_at' => now('UTC')->addDays($i + 2), 'ends_at' => now('UTC')->addDays($i + 2)->addHours(1)]);
        ClassroomPost::factory()->create(['cohort_id' => $cohort->id, 'author_id' => User::factory()->create()->id, 'type' => ClassroomPostType::Announcement, 'posted_as_admin' => true]);
        CohortFacilitator::query()->create(['cohort_id' => $cohort->id, 'user_id' => userWithRole('instructor')->id, 'role' => FacilitatorRole::Mentor]);
    }

    expect(homeQueries('/api/v1/student/dashboard'))->toBe($small)->and($small)->toBeLessThanOrEqual(15); // stage 9 added three reads (points, streak, badges); the bound was 14 when they were null
});

test('the state endpoint makes the same number of queries for one or many enrolments', function (): void {
    homeEnrolment($this->student, EnrolmentStatus::Active, homeCohort());
    Sanctum::actingAs($this->student);

    homeQueries('/api/v1/student/state');
    $small = homeQueries('/api/v1/student/state');

    for ($i = 0; $i < 5; $i++) {
        $programme = Programme::factory()->create();
        homeEnrolment($this->student, EnrolmentStatus::Completed, homeCohort($programme), $programme);
    }

    expect(homeQueries('/api/v1/student/state'))->toBe($small);
});

test('the waiting state makes a fixed number of queries', function (): void {
    homeEnrolment($this->student, EnrolmentStatus::Paid);
    Sanctum::actingAs($this->student);

    homeQueries('/api/v1/student/state');

    expect(homeQueries('/api/v1/student/state'))->toBeLessThanOrEqual(10);
});
