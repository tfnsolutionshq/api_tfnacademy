<?php

declare(strict_types=1);

use App\Actions\Admin\Admissions\CreateStudentUser;
use App\Actions\Admin\Notifications\ListNotifications;
use App\Enums\NotificationChannel;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Enrolment;
use App\Models\LookupOption;
use App\Models\NotificationDelivery;
use App\Models\Payment;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\TalentProfile;
use App\Notifications\ApplicantPaymentConfirmedNotification;
use App\Notifications\CustomTemplateNotification;
use App\Notifications\StudentInvitationNotification;
use Database\Seeders\LookupOptionSeeder;
use Database\Seeders\NotificationTemplateSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StudentAccessSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

const STUDENT_API = '/api/v1/student';

beforeEach(function (): void {
    Http::fake();
    $this->seed(LookupOptionSeeder::class);
    seedRolesAndPermissions();
});

/**
 * @return list<array{0: string, 1: string}>
 */
function studentEndpoints(): array
{
    return [
        ['GET', '/profile'], ['PATCH', '/profile'],
        ['GET', '/notification-preferences'], ['PUT', '/notification-preferences'],
        ['GET', '/leaderboard-visibility'], ['PUT', '/leaderboard-visibility'],
    ];
}

/* ---- access ---- */

test('every student route needs a token, an active account, a changed password and its own permission', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/student/'));

    expect($routes->count())->toBeGreaterThanOrEqual(count(studentEndpoints()));

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();

        // The one signed download has no bearer token (an <img>, <video> or <a> cannot send one). Its signature is bound to
        // the user and enrolment, and its controller re-checks the account, permission and ownership.
        if ($route->getName() === 'student.signed.learn.file') {
            expect($middleware)->toContain('signed', 'throttle:student-download')->not->toContain('auth:sanctum');

            continue;
        }

        // A classroom attachment is opened by an <img> or <a>, so it is signed too. The link is bound to the learner it was
        // issued to; its controller re-checks the account, permission, cohort enrolment and that the post is still visible.
        if ($route->getName() === 'student.signed.classroom.attachment') {
            expect($middleware)->toContain('signed', 'throttle:student-download')->not->toContain('auth:sanctum');

            continue;
        }

        // A certificate PDF is opened by an <a>, so it is signed too. The link is bound to the learner it was issued to; its
        // controller re-checks the account, password state, both permissions, ownership and that it is still issued.
        if ($route->getName() === 'student.signed.certificates.pdf') {
            expect($middleware)->toContain('signed', 'throttle:student-download')->not->toContain('auth:sanctum');

            continue;
        }

        // The opt-in calendar subscription feed has no bearer token either (a calendar app cannot send one). Its 256-bit
        // secret is stored only as a hash, and its controller re-checks the account, password state and both permissions.
        if ($route->getName() === 'student.signed.schedule.feed') {
            expect($middleware)->toContain('throttle:student-feed')->not->toContain('auth:sanctum');

            continue;
        }

        // The approved exception: `student.state` must answer while a password change is still required, so the server
        // can report it. It keeps every other protection.
        $required = $route->getName() === 'student.state'
            ? ['auth:sanctum', 'active', 'can:student.access', 'throttle:student-api']
            : ['auth:sanctum', 'active', 'password.changed', 'can:student.access', 'throttle:student-api'];

        expect($middleware)->toContain(...$required)
            ->and(collect($middleware)->filter(fn (string $mw) => str_starts_with($mw, 'can:student-')))->not->toBeEmpty();
    }

    $withoutPasswordGate = $routes->filter(fn ($route) => ! in_array('password.changed', $route->gatherMiddleware(), true))
        ->map(fn ($route) => $route->getName())->sort()->values()->all();
    expect($withoutPasswordGate)->toBe(['student.signed.certificates.pdf', 'student.signed.classroom.attachment', 'student.signed.learn.file', 'student.signed.schedule.feed', 'student.state']);
});

test('a guest gets 401', function (string $method, string $path): void {
    $this->json($method, STUDENT_API.$path)->assertUnauthorized();
})->with(studentEndpoints());

test('a deactivated student gets 403', function (string $method, string $path): void {
    $headers = ['Authorization' => 'Bearer '.tokenFor(userWithRole('student', ['is_active' => false]))];

    $this->json($method, STUDENT_API.$path, [], $headers)->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DEACTIVATED');
})->with(studentEndpoints());

test('staff and instructor tokens get 403', function (string $role): void {
    actingAsRole($role);

    foreach (studentEndpoints() as [$method, $path]) {
        $this->json($method, STUDENT_API.$path)->assertForbidden();
    }
})->with(['admin', 'admissions-officer', 'finance-officer', 'support', 'instructor']);

test('a super-admin passes the gate and sees only their own profile', function (): void {
    userWithRole('student', ['name' => 'Some Student']);
    $super = actingAsRole('super-admin');

    $this->getJson(STUDENT_API.'/profile')->assertOk()->assertJsonPath('data.email', $super->email);
});

/* ---- first login ---- */

test('a new account from admin or payment must set a password before any student endpoint works', function (): void {
    Notification::fake();
    $application = Application::factory()->create(['email' => 'new.student@gmail.com']);
    $student = app(CreateStudentUser::class)->handle($application);
    $headers = ['Authorization' => 'Bearer '.tokenFor($student)];

    foreach (studentEndpoints() as [$method, $path]) {
        $this->json($method, STUDENT_API.$path, [], $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }

    // They cannot know the random password, so they set one through "Forgot password".
    $this->postJson('/api/v1/auth/reset-password', [
        'email' => $student->email,
        'token' => Password::broker()->createToken($student),
        'password' => 'A-Fresh-Passphrase-4471!',
        'password_confirmation' => 'A-Fresh-Passphrase-4471!',
    ])->assertOk();

    app('auth')->forgetGuards();
    $login = $this->postJson('/api/v1/auth/login', ['email' => $student->email, 'password' => 'A-Fresh-Passphrase-4471!'])->assertOk();

    expect($login->json('data.user.permissions'))->toEqualCanonicalizing(StudentAccessSeeder::permissions());
    $this->getJson(STUDENT_API.'/profile', ['Authorization' => 'Bearer '.$login->json('data.token')])->assertOk();
});

test('the welcome email gives a new student a set-password button', function (): void {
    $this->seed(NotificationTemplateSeeder::class);
    $student = userWithRole('student');

    $mail = (new StudentInvitationNotification('token', Application::factory()->create()))->toMail($student);

    expect($mail->actionText)->toBe('Set your password')
        ->and($mail->actionUrl)->toContain('/set-password?token=token&email=');
});

/* ---- profile ---- */

test('the profile shows the latest application details until the student saves their own', function (): void {
    $student = userWithRole('student', ['email' => 'ada@gmail.com', 'phone' => '+2348010000000']);
    Application::factory()->create(['email' => 'ADA@gmail.com', 'state' => 'Anambra', 'whatsapp' => '+2348022222222']);
    Application::factory()->create(['email' => 'other@gmail.com', 'state' => 'Lagos']);
    Sanctum::actingAs($student);

    $this->getJson(STUDENT_API.'/profile')->assertOk()->assertExactJson(['data' => [
        'name' => $student->name,
        'email' => 'ada@gmail.com',
        'phone' => '+2348010000000',
        'state' => 'Anambra',
        'whatsapp' => '+2348022222222',
    ]]);

    expect(StudentProfile::query()->count())->toBe(0);
});

test('an application linked by enrolment counts as the student\'s own', function (): void {
    $student = userWithRole('student');
    $application = Application::factory()->create(['state' => 'Enugu']);
    Enrolment::query()->create([
        'application_id' => $application->id,
        'programme_id' => $application->programme_id,
        'user_id' => $student->id,
        'status' => 'paid',
    ]);
    Sanctum::actingAs($student);

    $this->getJson(STUDENT_API.'/profile')->assertJsonPath('data.state', 'Enugu');
});

test('a student updates their own profile only, with numbers normalised and the change audited', function (): void {
    $other = userWithRole('student', ['name' => 'Other Person']);
    $student = actingAsRole('student');
    $state = LookupOption::query()->where('group', 'states')->value('label');

    $this->patchJson(STUDENT_API.'/profile', [
        'name' => 'Ada Obi',
        'phone' => '0803 123 4567',
        'whatsapp' => '2348098765432',
        'state' => $state,
        'user_id' => $other->id,
    ])->assertOk()
        ->assertJsonPath('data.name', 'Ada Obi')
        ->assertJsonPath('data.phone', '+2348031234567')
        ->assertJsonPath('data.whatsapp', '+2348098765432')
        ->assertJsonPath('data.state', $state)
        ->assertJsonPath('data.email', $student->email);

    expect($other->refresh()->name)->toBe('Other Person')
        ->and(StudentProfile::query()->pluck('user_id')->all())->toBe([$student->id]);

    $audit = AuditLog::query()->where('action', 'student.profile_updated')->sole();
    expect($audit->actor_id)->toBe($student->id)
        ->and($audit->metadata['fields'])->toEqualCanonicalizing(['name', 'phone', 'state', 'whatsapp'])
        ->and(json_encode($audit->metadata))->not->toContain('+234');
});

test('saving nothing new writes no audit record', function (): void {
    $student = actingAsRole('student');

    $this->patchJson(STUDENT_API.'/profile', ['name' => $student->name])->assertOk();
    $this->patchJson(STUDENT_API.'/profile', [])->assertOk();

    expect(auditCount('student.profile_updated'))->toBe(0);
});

test('profile validation', function (array $payload, string $field): void {
    $student = actingAsRole('student');

    $this->patchJson(STUDENT_API.'/profile', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);

    expect($student->refresh()->only(['name', 'email']))->toBe(['name' => $student->name, 'email' => $student->email]);
})->with([
    'email change' => [['email' => 'new@gmail.com'], 'email'],
    'one-word name' => [['name' => 'Ada'], 'name'],
    'empty name' => [['name' => ''], 'name'],
    'bad phone' => [['phone' => '12345'], 'phone'],
    'bad whatsapp' => [['whatsapp' => 'abc'], 'whatsapp'],
    'state too long' => [['state' => str_repeat('a', 101)], 'state'],
]);

/* ---- preferences ---- */

test('preferences and leaderboard visibility default to on, are saved per user and audited', function (): void {
    $other = userWithRole('student');
    $student = actingAsRole('student');

    $this->getJson(STUDENT_API.'/notification-preferences')->assertExactJson(['data' => ['email' => true, 'whatsapp' => true, 'in_app' => true]]);
    $this->getJson(STUDENT_API.'/leaderboard-visibility')->assertExactJson(['data' => ['visible' => true]]);

    $this->putJson(STUDENT_API.'/notification-preferences', ['email' => false, 'whatsapp' => true, 'in_app' => false])
        ->assertOk()->assertExactJson(['data' => ['email' => false, 'whatsapp' => true, 'in_app' => false]]);
    $this->putJson(STUDENT_API.'/leaderboard-visibility', ['visible' => false])
        ->assertOk()->assertExactJson(['data' => ['visible' => false]]);

    expect(StudentProfile::forUser($student)->leaderboard_visible)->toBeFalse()
        ->and(StudentProfile::forUser($other)->notify_email)->toBeTrue()
        ->and(auditCount('student.notification_preferences_updated', $student->id))->toBe(1)
        ->and(auditCount('student.leaderboard_visibility_updated', $student->id))->toBe(1);
});

test('preference validation', function (): void {
    actingAsRole('student');

    $this->putJson(STUDENT_API.'/notification-preferences', ['email' => 'maybe'])
        ->assertUnprocessable()->assertJsonValidationErrors(['email', 'whatsapp', 'in_app']);
    $this->putJson(STUDENT_API.'/leaderboard-visibility', [])->assertUnprocessable()->assertJsonValidationErrors('visible');
});

test('switches stop optional messages but never the welcome or receipt email', function (): void {
    $this->seed(NotificationTemplateSeeder::class);
    $student = userWithRole('student', ['email' => 'quiet@gmail.com']);
    StudentProfile::factory()->create(['user_id' => $student->id, 'notify_email' => false, 'notify_in_app' => false]);
    $application = Application::factory()->create(['email' => 'quiet@gmail.com']);

    $student->notify(new CustomTemplateNotification('news', 'News', 'Hello', [
        NotificationChannel::Email->value => true,
        NotificationChannel::InApp->value => true,
    ]));
    $student->notify(new StudentInvitationNotification('token', $application));
    $application->notify(new ApplicantPaymentConfirmedNotification(
        Payment::factory()->create(['application_id' => $application->id]),
        $application,
    ));

    $status = fn (string $key, NotificationChannel $channel) => NotificationDelivery::query()
        ->where('template_key', $key)->where('channel', $channel->value)->value('status');

    expect($status('news', NotificationChannel::Email))->toBe('skipped')
        ->and($status('news', NotificationChannel::InApp))->toBe('skipped')
        ->and($status('welcome', NotificationChannel::Email))->toBe('sent')
        ->and($status('payment_receipt', NotificationChannel::Email))->toBe('sent')
        ->and(app(ListNotifications::class)->unreadCount($student))->toBe(0);
});

/* ---- talent consent (existing endpoint) ---- */

test('consent is recorded without publishing, and withdrawal is audited and visible to staff', function (): void {
    $student = userWithRole('student');
    $profile = TalentProfile::factory()->create(['user_id' => $student->id, 'consent_given_at' => null, 'is_published' => false]);
    Sanctum::actingAs($student);

    $this->putJson('/api/v1/me/talent-consent', ['consent' => true])->assertOk()->assertJsonPath('data.is_published', false);
    expect($profile->refresh()->consent_given_at)->not->toBeNull();

    $this->putJson('/api/v1/me/talent-consent', ['consent' => false])->assertOk();
    expect(auditCount('talent.consent_withdrawn', $student->id))->toBe(1);

    actingAsRole('super-admin');
    $this->getJson("/api/v1/admin/content/talent/{$profile->id}")->assertOk()->assertJsonPath('data.consent', false);
});

test('running the role seeder again keeps the student permissions and grants them to nobody else', function (): void {
    app(RolesAndPermissionsSeeder::class)->run();

    $holders = Role::query()->with('permissions')->get()
        ->filter(fn ($role) => $role->permissions->pluck('name')->contains('student.access'))
        ->pluck('name')->all();

    expect($holders)->toBe(['student']);
});
