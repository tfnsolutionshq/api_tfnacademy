<?php

declare(strict_types=1);

use App\Models\Application;
use App\Models\AptitudeQuestion;
use App\Models\AssignmentSubmission;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\CareerRole;
use App\Models\Certificate;
use App\Models\Certification;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\DataExport;
use App\Models\Enrolment;
use App\Models\Faq;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Models\InboxRequest;
use App\Models\LevelModule;
use App\Models\MediaAsset;
use App\Models\ModuleItem;
use App\Models\NotificationTemplate;
use App\Models\Payment;
use App\Models\ProgrammeCategory;
use App\Models\ProgrammeLevel;
use App\Models\ProgrammeVersion;
use App\Models\PromoCode;
use App\Models\QuizQuestion;
use App\Models\Role;
use App\Models\TalentProfile;
use App\Models\Testimonial;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoCategory;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

test('every admin route sits in the admin group and declares its own permission', function (): void {
    $routes = adminRoutes();

    expect($routes->count())->toBeGreaterThan(20);

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();
        $name = (string) $route->getName();

        foreach (['auth:sanctum', 'active', 'password.changed', 'can:admin.access'] as $required) {
            expect(in_array($required, $middleware, true))->toBeTrue("[{$name}] is missing group middleware {$required}");
        }

        expect(str_starts_with($route->uri(), 'api/v1/admin/'))->toBeTrue("[{$name}] must live under /api/v1/admin");

        $ownPermissions = collect($middleware)->filter(
            static fn (mixed $mw): bool => is_string($mw) && str_starts_with($mw, 'can:') && $mw !== 'can:admin.access',
        );

        // Only the ping route and the caller-scoped notification routes rely on the staff pass alone.
        $staffPassOnly = ['admin.ping', 'admin.dashboard', 'admin.notifications.index', 'admin.notifications.read', 'admin.notifications.read-all'];

        if (! in_array($name, $staffPassOnly, true)) {
            expect($ownPermissions->isNotEmpty())->toBeTrue("[{$name}] must declare a specific permission with can:");
        }
    }
});

test('the signed download route is the only unauthenticated admin route and is signed and throttled', function (): void {
    $route = Route::getRoutes()->getByName('admin.files.download');

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('signed')
        ->and($route->gatherMiddleware())->not->toContain('auth:sanctum');

    $unauthenticated = collect(Route::getRoutes()->getRoutes())->filter(
        static fn (RoutingRoute $r): bool => str_starts_with($r->uri(), 'api/v1/admin/')
            && ! in_array('auth:sanctum', $r->gatherMiddleware(), true),
    );

    expect($unauthenticated)->toHaveCount(1);
});

/**
 * Fills route parameters with real records so model binding succeeds and the 403 comes from the permission check.
 *
 * @return array{string, string} [method, uri]
 */
function resolvedAdminRequest(RoutingRoute $route): array
{
    $staff = User::query()->where('email', 'inventory-staff@example.com')->first()
        ?? tap(User::factory()->create(['email' => 'inventory-staff@example.com']), fn (User $u) => $u->assignRole('support'));
    $role = Role::query()->where('name', 'support')->firstOrFail();
    $media = MediaAsset::query()->first() ?? MediaAsset::query()->create([
        'disk' => 'local', 'path' => 'uploads/test/x.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10,
    ]);

    $cohort = Cohort::query()->first() ?? Cohort::factory()->create();
    $application = Application::query()->first() ?? Application::factory()->create(['programme_id' => $cohort->programme_id]);
    $programme = $cohort->programme()->firstOrFail();
    $level = ProgrammeLevel::query()->first() ?? ProgrammeLevel::factory()->create(['programme_id' => $programme->id]);
    $version = ProgrammeVersion::query()->firstOrCreate(['programme_id' => $programme->id, 'version' => 1], ['snapshot' => []]);
    $session = ClassSession::query()->first() ?? ClassSession::factory()->create(['cohort_id' => $cohort->id]);
    $enrolment = Enrolment::query()->first() ?? Enrolment::factory()->create(['cohort_id' => $cohort->id]);
    $module = LevelModule::query()->where('programme_level_id', $level->id)->first() ?? LevelModule::factory()->create(['programme_level_id' => $level->id]);
    $moduleItem = ModuleItem::query()->where('level_module_id', $module->id)->first() ?? ModuleItem::factory()->assignment()->create(['level_module_id' => $module->id]);
    $submission = AssignmentSubmission::query()->first() ?? AssignmentSubmission::query()->create([
        'enrolment_id' => $enrolment->id, 'module_item_id' => $moduleItem->id, 'notes' => 'work', 'submitted_at' => now(),
    ]);

    $quizQuestion = QuizQuestion::query()->where('module_item_id', $moduleItem->id)->first() ?? QuizQuestion::factory()->create(['module_item_id' => $moduleItem->id]);

    $parameters = [
        '{staff}' => $staff->id,
        '{role}' => $role->id,
        '{media}' => $media->id,
        '{notification}' => fake()->uuid(),
        '{programme}' => $programme->id,
        '{level}' => $level->id,
        '{module}' => $module->id,
        '{item}' => $moduleItem->id,
        '{submission}' => $submission->id,
        '{question}' => $quizQuestion->id,
        '{aptitudeQuestion}' => (AptitudeQuestion::query()->first() ?? AptitudeQuestion::factory()->create())->id,
        '{space}' => (HubSpace::query()->first() ?? HubSpace::factory()->create())->id,
        '{booking}' => (HubBooking::query()->first() ?? HubBooking::factory()->create())->id,
        '{certificate}' => (Certificate::query()->first() ?? Certificate::factory()->create(['programme_id' => $programme->id]))->id,
        '{certification}' => (Certification::query()->first() ?? Certification::factory()->create())->id,
        '{version}' => $version->id,
        '{cohort}' => $cohort->id,
        '{session}' => $session->id,
        '{enrolment}' => $enrolment->id,
        '{facilitator}' => $staff->id,
        '{student}' => (User::query()->students()->first() ?? userWithRole('student'))->id,
        '{instructor}' => (User::query()->facilitators()->where('email', 'inventory-instructor@example.com')->first()
            ?? userWithRole('instructor', ['email' => 'inventory-instructor@example.com']))->id,
        '{application}' => $application->id,
        '{report}' => 'conversion',
        '{integrationKey}' => 'paystack',
        '{notificationTemplate}' => NotificationTemplate::query()->firstOrFail()->id,
        '{post}' => (BlogPost::query()->first() ?? BlogPost::factory()->create())->id,
        '{blogCategory}' => (BlogCategory::query()->first() ?? BlogCategory::factory()->create())->id,
        '{videoCategory}' => (VideoCategory::query()->first() ?? VideoCategory::factory()->create())->id,
        '{programmeCategory}' => (ProgrammeCategory::query()->first() ?? ProgrammeCategory::factory()->create())->id,
        '{story}' => (Testimonial::query()->first() ?? Testimonial::factory()->create(['programme_id' => $programme->id]))->id,
        '{talentProfile}' => (TalentProfile::query()->first() ?? TalentProfile::factory()->create(['programme_id' => $programme->id]))->id,
        '{careerRole}' => (CareerRole::query()->first() ?? CareerRole::factory()->create())->id,
        '{faq}' => (Faq::query()->first() ?? Faq::factory()->create())->id,
        '{video}' => (Video::query()->first() ?? Video::factory()->create())->id,
        '{classroomPost}' => (ClassroomPost::query()->first() ?? ClassroomPost::factory()->create(['cohort_id' => $cohort->id]))->id,
        '{inboxRequest}' => InboxRequest::query()->firstOrFail()->id,
        '{action}' => 'approve',
        '{payment}' => (Payment::query()->first() ?? Payment::factory()->create(['application_id' => $application->id]))->id,
        '{promoCode}' => (PromoCode::query()->first() ?? PromoCode::factory()->create())->id,
        '{export}' => (DataExport::query()->first() ?? DataExport::query()->create(['type' => 'payments', 'status' => 'pending']))->id,
    ];

    $uri = str_replace(array_keys($parameters), array_values($parameters), '/'.$route->uri());

    $method = collect($route->methods())->first(static fn (string $m): bool => $m !== 'HEAD');

    return [(string) $method, $uri];
}

test('guests get 401 on every admin route', function (): void {
    seedRolesAndPermissions();

    foreach (adminRoutes() as $route) {
        [$method, $uri] = resolvedAdminRequest($route);

        $this->json($method, $uri)->assertUnauthorized();
    }
});

test('facilitator (instructor) and student tokens get 403 on every admin route', function (string $role): void {
    seedRolesAndPermissions();

    // One user calls every route here, which now exceeds the 120/minute admin limit. Only authorisation is under test.
    $this->withoutMiddleware(ThrottleRequests::class);

    $user = userWithRole($role);
    $token = tokenFor($user);

    foreach (adminRoutes() as $route) {
        [$method, $uri] = resolvedAdminRequest($route);

        $this->withToken($token)->json($method, $uri)->assertForbidden("{$method} {$uri} should be 403 for {$role}");
    }
})->with(['instructor', 'student']);

test('a staff user without the route permission gets 403 on every admin route they lack', function (): void {
    seedRolesAndPermissions();

    // support holds the staff pass and contact/application read permissions only.
    $user = userWithRole('support');
    Sanctum::actingAs($user, ['*']);

    foreach (['staff', 'roles', 'permission-matrix', 'settings', 'activity', 'files'] as $path) {
        $this->getJson("/api/v1/admin/{$path}")->assertForbidden();
    }
});

test('staff holding no permission beyond the staff pass are refused on every admin route', function (): void {
    seedRolesAndPermissions();
    $this->withoutMiddleware(ThrottleRequests::class);

    actingAsUserWithPermission('admin.access');

    // Own-notification routes and the dashboard (which filters its own blocks) rely on the staff pass alone.
    $open = ['admin.ping', 'admin.dashboard', 'admin.notifications.index', 'admin.notifications.read', 'admin.notifications.read-all'];

    foreach (adminRoutes() as $route) {
        if (in_array($route->getName(), $open, true)) {
            continue;
        }

        [$method, $uri] = resolvedAdminRequest($route);
        $this->json($method, $uri)->assertForbidden("{$method} {$uri} is open without a permission");
    }

    expect($this->getJson('/api/v1/admin/dashboard')->assertOk()->json('data.kpis'))->toBe([]);
});
