<?php

declare(strict_types=1);

use App\Actions\Admin\Admissions\CreateStudentUser;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\LookupGroup;
use App\Enums\StudentStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\CohortFacilitator;
use App\Models\Enrolment;
use App\Models\InboxRequest;
use App\Models\LookupOption;
use App\Models\PersonalAccessToken;
use App\Models\Programme;
use App\Models\Role;
use App\Models\SeatReservation;
use App\Models\User;
use App\Notifications\FacilitatorInvitationNotification;
use App\Notifications\PasswordResetByAdminNotification;
use App\Notifications\StaffInvitationNotification;
use App\Notifications\StudentInvitationNotification;
use Database\Seeders\AdminPeoplePermissionsSeeder;
use Database\Seeders\LookupOptionSeeder;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

const STUDENTS = '/api/v1/admin/students';
const FACILITATORS = '/api/v1/admin/facilitators';

beforeEach(function (): void {
    Notification::fake();
    seedRolesAndPermissions();
});

/**
 * @param  list<EnrolmentStatus>  $statuses
 * @param  array<string, mixed>  $attributes
 */
function studentWith(array $statuses = [], array $attributes = []): User
{
    $student = userWithRole('student', $attributes);

    foreach ($statuses as $status) {
        Enrolment::factory()->create(['user_id' => $student->id, 'status' => $status]);
    }

    return $student;
}

/** @return array<string, mixed> */
function applicantDetails(Programme $programme, array $overrides = []): array
{
    app(LookupOptionSeeder::class)->run();

    $label = static fn (LookupGroup $group): string => (string) LookupOption::query()
        ->forGroup($group)->where('is_enabled', true)->value('label');

    return [
        'programme_id' => $programme->id,
        'gender' => $label(LookupGroup::Genders),
        'dob' => now()->subYears(25)->toDateString(),
        'phone' => '08031234567',
        'state' => $label(LookupGroup::States),
        'address' => '4 Zik Avenue, Awka',
        'education_level' => $label(LookupGroup::EducationLevels),
        'current_status' => $label(LookupGroup::CurrentStatuses),
        'environment' => 'inperson',
        'consent' => true,
        ...$overrides,
    ];
}

// Derived status ------------------------------------------------------------

test('derived status matrix: accessor and query scope agree', function (bool $active, array $enrolments, StudentStatus $expected): void {
    $student = studentWith($enrolments, ['is_active' => $active]);

    expect($student->load('enrolments')->studentStatus())->toBe($expected);

    foreach (StudentStatus::cases() as $status) {
        expect(User::query()->students()->withStudentStatus($status)->whereKey($student->id)->exists())
            ->toBe($status === $expected, "scope {$status->value}");
    }
})->with([
    'no enrolment' => [true, [], StudentStatus::None],
    'withdrawn only' => [true, [EnrolmentStatus::Withdrawn], StudentStatus::None],
    'awaiting payment' => [true, [EnrolmentStatus::AwaitingPayment], StudentStatus::AwaitingPayment],
    'paid, no cohort' => [true, [EnrolmentStatus::Paid], StudentStatus::AwaitingAllocation],
    'active' => [true, [EnrolmentStatus::Active], StudentStatus::Active],
    'completed' => [true, [EnrolmentStatus::Completed], StudentStatus::Completed],
    'active beats awaiting payment' => [true, [EnrolmentStatus::AwaitingPayment, EnrolmentStatus::Active], StudentStatus::Active],
    'active beats paid' => [true, [EnrolmentStatus::Paid, EnrolmentStatus::Active], StudentStatus::Active],
    'allocation beats awaiting payment' => [true, [EnrolmentStatus::AwaitingPayment, EnrolmentStatus::Paid], StudentStatus::AwaitingAllocation],
    'awaiting payment beats completed' => [true, [EnrolmentStatus::Completed, EnrolmentStatus::AwaitingPayment], StudentStatus::AwaitingPayment],
    'completed beats withdrawn' => [true, [EnrolmentStatus::Withdrawn, EnrolmentStatus::Completed], StudentStatus::Completed],
    'deactivated beats active' => [false, [EnrolmentStatus::Active], StudentStatus::Deactivated],
    'deactivated with nothing' => [false, [], StudentStatus::Deactivated],
]);

// Lists ---------------------------------------------------------------------

test('the student list supports search, every filter, every sort and pagination bounds', function (): void {
    actingAsRole('admissions-officer');
    $ada = studentWith([EnrolmentStatus::Active], ['name' => 'Ada', 'email' => 'a@example.com', 'phone' => '08030000001']);
    $bola = studentWith([EnrolmentStatus::Paid], ['name' => 'Bola', 'email' => 'b@example.com', 'last_login_at' => now()]);
    User::query()->whereKey($ada->id)->update(['created_at' => now()->subDay(), 'last_login_at' => now()->subDay()]);
    $cohort = Cohort::factory()->create();
    $ada->enrolments()->first()->update(['cohort_id' => $cohort->id]);

    $names = fn (string $query): array => $this->getJson(STUDENTS."?{$query}")->assertOk()->json('data.*.name');

    expect($names(''))->toBe(['Ada', 'Bola'])
        ->and($names('q=bol'))->toBe(['Bola'])
        ->and($names('q=a@example'))->toBe(['Ada'])
        ->and($names('q=0000001'))->toBe(['Ada'])
        ->and($names('filter[status]=active'))->toBe(['Ada'])
        ->and($names('filter[status]=awaiting_allocation'))->toBe(['Bola'])
        ->and($names("filter[programme_id]={$bola->enrolments()->first()->programme_id}"))->toBe(['Bola'])
        ->and($names("filter[cohort_id]={$cohort->id}"))->toBe(['Ada']);

    foreach (['name', 'email', 'created_at', 'last_login_at'] as $sort) {
        expect($names("sort={$sort}"))->toBe(['Ada', 'Bola'], $sort)
            ->and($names("sort=-{$sort}"))->toBe(['Bola', 'Ada'], "-{$sort}");
    }

    $this->getJson(STUDENTS.'?per_page=1&page=2')->assertOk()->assertJsonPath('data.0.name', 'Bola')->assertJsonPath('meta.total', 2);
    $this->getJson(STUDENTS.'?per_page=101')->assertUnprocessable();
    $this->getJson(STUDENTS.'?filter[password]=x')->assertUnprocessable();
    $this->getJson(STUDENTS.'?filter[status]=nonsense')->assertUnprocessable();
    $this->getJson(STUDENTS.'?sort=password')->assertUnprocessable();
});

test('the facilitator list includes inactive accounts and supports its filters', function (): void {
    actingAsRole('super-admin');
    userWithRole('instructor', ['name' => 'Amy']);
    userWithRole('instructor', ['name' => 'Zed', 'is_active' => false]);

    $names = fn (string $query): array => $this->getJson(FACILITATORS."?{$query}")->assertOk()->json('data.*.name');

    expect($names(''))->toBe(['Amy', 'Zed'])
        ->and($names('filter[is_active]=false'))->toBe(['Zed'])
        ->and($names('q=amy'))->toBe(['Amy']);

    $this->getJson(FACILITATORS.'?per_page=101')->assertUnprocessable();
    $this->getJson(FACILITATORS.'?filter[email]=x')->assertUnprocessable();
    $this->getJson(FACILITATORS.'?sort=password')->assertUnprocessable();
});

// Accounts ------------------------------------------------------------------

test('creating a student invites them; an existing email returns 409 with the student id', function (): void {
    $actor = actingAsRole('admissions-officer');

    $id = $this->postJson(STUDENTS, ['name' => 'Ada Obi', 'email' => 'Ada@Example.com'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'ada@example.com')
        ->assertJsonPath('data.status', 'none')
        ->json('data.id');

    $this->postJson(STUDENTS, ['name' => 'Ada Again', 'email' => ' ADA@example.com '])
        ->assertConflict()
        ->assertJsonPath('student_id', $id);

    Notification::assertSentToTimes(User::query()->findOrFail($id), StudentInvitationNotification::class, 1);
    expect(auditCount('student.created', $actor->id))->toBe(1);

    $this->postJson(STUDENTS, [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email']);
});

test('one email is one account across programmes, and invites are not repeated while the link is live', function (): void {
    $this->travelTo(now()->startOfHour());
    $first = Application::factory()->create(['email' => 'same@example.com']);
    $second = Application::factory()->create(['email' => 'Same@Example.com']);

    foreach ([$first, $second] as $application) {
        Enrolment::factory()->create(['application_id' => $application->id, 'status' => EnrolmentStatus::Paid]);
    }

    $student = app(CreateStudentUser::class)->handle($first);
    app(CreateStudentUser::class)->handle($second);

    expect(User::query()->where('email', 'same@example.com')->count())->toBe(1)
        ->and($student->enrolments()->count())->toBe(2);
    Notification::assertSentToTimes($student, StudentInvitationNotification::class, 1);

    $this->travel(61)->minutes();
    app(CreateStudentUser::class)->handle($second);
    Notification::assertSentToTimes($student, StudentInvitationNotification::class, 2);
});

test('different dates of birth under one email are flagged for review', function (): void {
    actingAsRole('super-admin');
    $student = studentWith();

    foreach (['2010-01-01', '2012-05-05'] as $dob) {
        $application = Application::factory()->create(['email' => $student->email, 'dob' => $dob]);
        Enrolment::factory()->create(['application_id' => $application->id, 'user_id' => $student->id]);
    }

    $this->getJson(STUDENTS."/{$student->id}")->assertOk()
        ->assertJsonPath('data.needs_identity_review', true)
        ->assertJsonCount(2, 'data.enrolments');
});

test('a payment with no admin action (online checkout) creates the account and links the enrolment', function (): void {
    $application = Application::factory()->create(['email' => 'online@example.com', 'status' => ApplicationStatus::AwaitingPayment]);
    Enrolment::factory()->create(['application_id' => $application->id, 'status' => EnrolmentStatus::Paid]);

    $application->update(['status' => ApplicationStatus::Paid]);

    $student = User::query()->where('email', 'online@example.com')->firstOrFail();
    expect($student->enrolments()->count())->toBe(1);
    Notification::assertSentToTimes($student, StudentInvitationNotification::class, 1);
});

test('students:link links by default and creates accounts only when asked', function (): void {
    $existing = studentWith([], ['email' => 'known@example.com']);

    foreach (['known@example.com', 'unknown@example.com'] as $email) {
        $application = Application::factory()->create(['email' => $email]);
        Enrolment::factory()->create(['application_id' => $application->id, 'status' => EnrolmentStatus::Active]);
    }

    $this->artisan('students:link --dry-run')->assertSuccessful();
    expect(Enrolment::query()->whereNotNull('user_id')->count())->toBe(0);

    $this->artisan('students:link')->assertSuccessful();
    expect($existing->enrolments()->count())->toBe(1)
        ->and(User::query()->where('email', 'unknown@example.com')->exists())->toBeFalse();
    Notification::assertNothingSent();

    $this->artisan('students:link --create-accounts')->assertSuccessful();
    expect(User::query()->where('email', 'unknown@example.com')->firstOrFail()->enrolments()->count())->toBe(1);
});

// Assigning -----------------------------------------------------------------

test('assigning a programme and cohort creates an unpaid enrolment holding a seat, outside the inbox', function (): void {
    $actor = actingAsRole('admissions-officer');
    $student = studentWith([], ['name' => 'Ada Obi']);
    $cohort = Cohort::factory()->create();
    $programme = $cohort->programme;
    $url = STUDENTS."/{$student->id}/enrolments";
    $details = applicantDetails($programme, ['cohort_id' => $cohort->id]);

    $this->postJson($url, ['programme_id' => $programme->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['gender', 'dob', 'consent']);
    $this->postJson($url, [...$details, 'dob' => now()->subYears(15)->toDateString()])
        ->assertUnprocessable()->assertJsonValidationErrors(['guardian_name', 'guardian_phone']);

    $this->postJson($url, $details)->assertCreated()
        ->assertJsonPath('data.status', 'awaiting_payment')
        ->assertJsonPath('data.enrolments.0.cohort.id', $cohort->id);

    expect($cohort->refresh()->seats_reserved)->toBe(1)
        ->and(SeatReservation::query()->value('expires_at'))->not->toBeNull()
        ->and(InboxRequest::query()->count())->toBe(0)
        ->and(auditCount('student.enrolled', $actor->id))->toBe(1);

    $this->artisan('inbox:backfill')->assertSuccessful();
    expect(InboxRequest::query()->count())->toBe(0);

    // A second live enrolment on the same programme is refused; another programme reuses the details.
    $this->postJson($url, $details)->assertConflict();

    $other = Programme::factory()->create();
    $this->postJson($url, ['programme_id' => $other->id, 'consent' => true])->assertCreated()->assertJsonCount(2, 'data.enrolments');
});

test('a full cohort, a wrong programme and an unpublished programme are refused without leaving records', function (): void {
    actingAsRole('super-admin');
    $student = studentWith([], ['name' => 'Ada Obi']);
    $full = Cohort::factory()->create(['seats_total' => 0]);
    $url = STUDENTS."/{$student->id}/enrolments";

    $this->postJson($url, applicantDetails($full->programme, ['cohort_id' => $full->id]))->assertConflict();
    $this->postJson($url, applicantDetails(Programme::factory()->create(), ['cohort_id' => $full->id]))->assertUnprocessable();
    $this->postJson($url, applicantDetails(Programme::factory()->unpublished()->create()))
        ->assertUnprocessable()->assertJsonValidationErrors(['programme_id']);

    expect(Application::query()->count())->toBe(0)->and(Enrolment::query()->count())->toBe(0);
});

test('a paid student waiting for a cohort is allocated, needing only the programme and cohort', function (): void {
    actingAsRole('admissions-officer');
    $student = studentWith();
    $cohort = Cohort::factory()->create();
    $application = Application::factory()->create([
        'email' => $student->email, 'programme_id' => $cohort->programme_id, 'status' => ApplicationStatus::Paid,
    ]);
    Enrolment::factory()->create(['application_id' => $application->id, 'user_id' => $student->id, 'status' => EnrolmentStatus::Paid]);

    $this->postJson(STUDENTS."/{$student->id}/enrolments", ['programme_id' => $cohort->programme_id, 'cohort_id' => $cohort->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonCount(1, 'data.enrolments');

    expect($cohort->refresh()->seats_taken)->toBe(1);
});

// Deactivation and passwords -------------------------------------------------

test('deactivating revokes tokens and blocks both logins; activating restores access', function (string $kind): void {
    $actor = actingAsRole('super-admin');
    $user = userWithRole($kind === 'students' ? 'student' : 'instructor');
    tokenFor($user);
    $url = "/api/v1/admin/{$kind}/{$user->id}";
    $subject = rtrim($kind, 's');

    $this->postJson("{$url}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);

    expect(PersonalAccessToken::query()->where('tokenable_id', $user->id)->count())->toBe(0)
        ->and(auditCount("{$subject}.deactivated", $actor->id))->toBe(1);

    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertForbidden();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'], ['Accept' => 'application/json'])->assertUnprocessable();
    $this->assertGuest('web');

    Sanctum::actingAs($actor, ['*']);
    $this->postJson("{$url}/activate")->assertOk()->assertJsonPath('data.is_active', true);
    expect(auditCount("{$subject}.activated", $actor->id))->toBe(1);
})->with(['students', 'facilitators']);

test('a deactivated user holding a live token is refused', function (): void {
    $officer = userWithRole('admissions-officer');
    $token = tokenFor($officer);
    $officer->forceFill(['is_active' => false])->save();

    $this->withToken($token)->getJson(STUDENTS)->assertForbidden();
});

test('resetting a student password emails a link and revokes tokens', function (): void {
    $actor = actingAsRole('admissions-officer');
    $student = studentWith();
    tokenFor($student);

    $this->postJson(STUDENTS."/{$student->id}/reset-password")->assertOk();

    expect(PersonalAccessToken::query()->where('tokenable_id', $student->id)->count())->toBe(0)
        ->and(auditCount('student.password_reset_sent', $actor->id))->toBe(1);
    Notification::assertSentTo($student, PasswordResetByAdminNotification::class);

    $student->forceFill(['is_active' => false])->save();
    $this->postJson(STUDENTS."/{$student->id}/reset-password")->assertConflict();
});

test('student and facilitator endpoints cannot touch an account with staff access, including the last super-admin', function (): void {
    $super = userWithRole('super-admin');
    $super->assignRole('student', 'instructor');
    tokenFor($super);

    actingAsRole('admissions-officer');

    foreach ([
        STUDENTS."/{$super->id}/deactivate",
        STUDENTS."/{$super->id}/reset-password",
        FACILITATORS."/{$super->id}/deactivate",
        FACILITATORS."/{$super->id}/resend-invite",
    ] as $url) {
        $this->postJson($url)->assertForbidden();
    }

    expect($super->refresh()->is_active)->toBeTrue()
        ->and(PersonalAccessToken::query()->where('tokenable_id', $super->id)->count())->toBe(1);

    // Even a super-admin cannot go round the last-super-admin protection this way.
    Sanctum::actingAs($super, ['*']);
    $this->postJson(STUDENTS."/{$super->id}/deactivate")->assertForbidden();
    $this->postJson("/api/v1/admin/staff/{$super->id}/deactivate")->assertConflict();
});

test('changing staff roles keeps the student role', function (): void {
    actingAsRole('super-admin');
    $staff = userWithRole('support');
    $staff->assignRole('student');

    $this->putJson("/api/v1/admin/staff/{$staff->id}/roles", ['roles' => ['finance-officer']])->assertOk();

    expect($staff->refresh()->getRoleNames()->sort()->values()->all())->toBe(['finance-officer', 'student']);
});

// Facilitators and staff invitations ------------------------------------------

test('a facilitator is invited, shown, assigned to a cohort and removed from it on deactivation', function (): void {
    $actor = actingAsRole('super-admin');
    $cohort = Cohort::factory()->create();

    $id = $this->postJson(FACILITATORS, ['name' => 'Ngozi Eze', 'email' => 'ngozi@example.com'])
        ->assertCreated()->assertJsonPath('data.must_change_password', true)->json('data.id');
    $facilitator = User::query()->findOrFail($id);

    Notification::assertSentTo($facilitator, FacilitatorInvitationNotification::class);
    expect($facilitator->can('admin.access'))->toBeFalse();

    $this->postJson(FACILITATORS, ['name' => 'Dup', 'email' => 'ngozi@example.com'])->assertUnprocessable();
    $this->postJson(FACILITATORS."/{$id}/resend-invite")->assertOk();
    $this->postJson(FACILITATORS."/{$id}/assignments", ['cohort_id' => $cohort->id, 'role' => 'lead'])
        ->assertOk()->assertJsonPath('data.cohorts.0.role', 'lead');
    $this->getJson(FACILITATORS."/{$id}")->assertOk()->assertJsonPath('data.cohorts.0.id', $cohort->id);
    $this->postJson(FACILITATORS."/{$id}/deactivate")->assertOk()->assertJsonPath('data.cohorts', []);
    $this->postJson(FACILITATORS."/{$id}/assignments", ['cohort_id' => $cohort->id, 'role' => 'lead'])->assertUnprocessable();

    expect(CohortFacilitator::query()->count())->toBe(0)
        ->and(auditCount('facilitator.invited', $actor->id))->toBe(1)
        ->and(auditCount('facilitator.invite_resent', $actor->id))->toBe(1);

    $this->getJson(FACILITATORS.'/'.userWithRole('support')->id)->assertNotFound();
});

test('a staff invitation can be resent until the password is set', function (): void {
    $actor = actingAsRole('super-admin');
    $staff = userWithRole('support');
    $url = "/api/v1/admin/staff/{$staff->id}/resend-invite";

    $this->postJson($url)->assertConflict();

    $staff->forceFill(['must_change_password' => true])->save();
    $this->postJson($url)->assertOk();

    Notification::assertSentTo($staff, StaffInvitationNotification::class);
    expect(auditCount('staff.invite_resent', $actor->id))->toBe(1);
});

// Permissions ---------------------------------------------------------------

test('people permissions follow the roles and do not give access to staff accounts', function (): void {
    $student = studentWith();

    actingAsRole('finance-officer');
    $this->getJson(STUDENTS)->assertForbidden();
    $this->getJson(FACILITATORS)->assertForbidden();

    actingAsUserWithPermission(['admin.access', 'students.view']);
    $this->getJson(STUDENTS."/{$student->id}")->assertOk();
    $this->getJson(STUDENTS)->assertForbidden();
    $this->postJson(STUDENTS."/{$student->id}/deactivate")->assertForbidden();

    actingAsRole('admissions-officer');
    $this->getJson(STUDENTS)->assertOk();
    $this->getJson('/api/v1/admin/staff')->assertForbidden();

    actingAsRole('super-admin');
    $this->getJson(STUDENTS)->assertOk();
    $this->getJson(STUDENTS.'/'.userWithRole('support')->id)->assertNotFound();
    $this->getJson(STUDENTS.'/00000000-0000-7000-8000-000000000000')->assertNotFound();
    $this->getJson(STUDENTS.'/not-a-uuid')->assertNotFound();
});

test('the live-database permission grant is additive and idempotent', function (): void {
    $custom = Role::query()->create(['name' => 'scheduler', 'guard_name' => 'web']);
    $custom->givePermissionTo(['admin.access', 'cohorts.update']);
    $officer = Role::query()->where('name', 'admissions-officer')->firstOrFail();
    $officer->revokePermissionTo(AdminPeoplePermissionsSeeder::newPermissions());
    $before = $officer->permissions()->count();

    AdminPeoplePermissionsSeeder::grant();
    AdminPeoplePermissionsSeeder::grant();

    expect($officer->permissions()->count())->toBe($before + 8)
        ->and($custom->fresh()->hasPermissionTo('facilitators.view-any'))->toBeTrue()
        ->and($custom->fresh()->hasPermissionTo('students.view-any'))->toBeFalse()
        ->and(Role::query()->where('name', 'instructor')->firstOrFail()->hasPermissionTo('facilitators.view-any'))->toBeFalse();
});
