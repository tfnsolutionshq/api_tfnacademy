<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Application;
use App\Models\ClassroomPost;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

/*
| Stage 11 route inventory. Every route of the student and applicant APIs is checked for its guards, and every list
| route is proved to use the shared list mechanism by what it refuses.
*/

/**
 * @return list<RouteDefinition>
 */
function invStudentRoutes(): array
{
    return array_values(array_filter(
        Route::getRoutes()->getRoutes(),
        fn (RouteDefinition $route): bool => str_starts_with($route->uri(), 'api/v1/student/'),
    ));
}

test('every signed-in student route has the full set of guards and its own student permission', function (): void {
    $signed = ['student.signed.certificates.pdf', 'student.signed.classroom.attachment', 'student.signed.learn.file', 'student.signed.schedule.feed'];
    $checked = 0;

    foreach (invStudentRoutes() as $route) {
        $name = (string) $route->getName();
        $middleware = $route->gatherMiddleware();

        expect($name)->toStartWith('student.');

        if (in_array($name, $signed, true)) {
            continue;
        }

        $required = ['auth:sanctum', 'active', 'can:student.access', 'throttle:student-api', ...($name === 'student.state' ? [] : ['password.changed'])];

        foreach ($required as $guard) {
            expect(in_array($guard, $middleware, true))->toBeTrue("{$name} lacks {$guard}");
        }

        $permissions = array_values(array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'can:student-')));
        expect($permissions)->not->toBeEmpty("{$name} declares no permission of its own");

        $checked++;
    }

    expect($checked)->toBeGreaterThan(50);
});

test('every applicant route is throttled and is never behind a login', function (): void {
    $routes = array_filter(Route::getRoutes()->getRoutes(), fn (RouteDefinition $route): bool => str_starts_with($route->uri(), 'api/v1/applicant/'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();

        expect(collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle:')))->toBeTrue("{$route->getName()} is not throttled")
            ->and(in_array('auth:sanctum', $middleware, true))->toBeFalse();
    }
});

test('no student route names a parameter student, and every id in a path is a uuid or a reference', function (): void {
    foreach (invStudentRoutes() as $route) {
        expect($route->parameterNames())->not->toContain('student');

        foreach ($route->parameterNames() as $parameter) {
            $constrained = isset($route->wheres[$parameter]) || in_array($parameter, ['reference', 'token'], true);
            expect($constrained)->toBeTrue("{$route->getName()} leaves {$parameter} unconstrained");
        }
    }
});

// ── list routes ─────────────────────────────────────────────────────────────

/**
 * The student routes that return a list, with what is needed to reach them. A new list route fails the discovery test
 * below until it is added here and proved.
 *
 * @return array<string, string>
 */
function invListRoutes(): array
{
    return [
        'student.applications.index' => '/applications',
        'student.certificates.index' => '/certificates',
        'student.classroom.posts.index' => '/classroom/posts',
        'student.classroom.posts.replies.index' => '/classroom/posts/{post}/replies',
        'student.notifications.index' => '/notifications',
        'student.payments.index' => '/payments',
        'student.schedule.past' => '/schedule/past',
        'student.schedule.upcoming' => '/schedule/upcoming',
        'student.scholarship-applications.index' => '/scholarship-applications',
    ];
}

test('the list routes are exactly the ones this test proves', function (): void {
    $found = collect(invStudentRoutes())
        ->map(fn (RouteDefinition $route) => (string) $route->getName())
        ->filter(fn (string $name) => str_ends_with($name, '.index') || in_array($name, ['student.schedule.past', 'student.schedule.upcoming'], true))
        ->sort()->values()->all();

    expect($found)->toBe(array_keys(invListRoutes()));
});

test('each list route refuses an unlisted sort, filter and size, which proves the shared list mechanism is wired', function (string $name, string $path): void {
    seedRolesAndPermissions();
    $programme = Programme::factory()->create();
    $cohort = Cohort::factory()->create(['programme_id' => $programme->id]);
    $student = userWithRole('student', ['email' => 'ada@gmail.com']);
    $app = Application::factory()->create(['programme_id' => $programme->id, 'email' => $student->email, 'status' => ApplicationStatus::Enrolled]);
    Enrolment::factory()->create(['application_id' => $app->id, 'programme_id' => $programme->id, 'cohort_id' => $cohort->id, 'user_id' => $student->id, 'status' => EnrolmentStatus::Active, 'activated_at' => now()->subDay()]);
    $post = ClassroomPost::factory()->create(['cohort_id' => $cohort->id, 'type' => 'discussion']);
    Sanctum::actingAs($student);

    $url = '/api/v1/student'.str_replace('{post}', $post->id, $path);

    $this->getJson($url)->assertOk();
    $this->getJson("{$url}?per_page=101")->assertUnprocessable();
    $this->getJson("{$url}?per_page=0")->assertUnprocessable();
    $this->getJson("{$url}?sort=__not_listed__")->assertUnprocessable();
    $this->getJson("{$url}?filter[__not_listed__]=1")->assertUnprocessable();
    $this->getJson("{$url}?per_page=1")->assertOk()->assertJsonPath('meta.per_page', 1);
})->with(fn () => collect(invListRoutes())->map(fn (string $path, string $name) => [$name, $path])->values()->all());

test('the leaderboard is the one top-N list, and it bounds its size', function (): void {
    seedRolesAndPermissions();
    $student = userWithRole('student');
    $programme = Programme::factory()->create();
    $cohort = Cohort::factory()->create(['programme_id' => $programme->id]);
    $app = Application::factory()->create(['programme_id' => $programme->id, 'email' => $student->email, 'status' => ApplicationStatus::Enrolled]);
    Enrolment::factory()->create(['application_id' => $app->id, 'programme_id' => $programme->id, 'cohort_id' => $cohort->id, 'user_id' => $student->id, 'status' => EnrolmentStatus::Active, 'activated_at' => now()->subDay()]);
    Sanctum::actingAs($student);

    $this->getJson('/api/v1/student/leaderboard?top=51')->assertUnprocessable();
    $this->getJson('/api/v1/student/leaderboard?top=0')->assertUnprocessable();
    $this->getJson('/api/v1/student/leaderboard?top=50')->assertOk();
    expect(User::query()->count())->toBe(1);
});
