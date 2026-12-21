<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\SubmissionStatus;
use App\Models\Application;
use App\Models\AssignmentSubmission;
use App\Models\BlogPost;
use App\Models\CareerRole;
use App\Models\Certificate;
use App\Models\Certification;
use App\Models\ClassroomLike;
use App\Models\ClassroomPost;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\CohortFacilitator;
use App\Models\Enrolment;
use App\Models\EnrolmentAssessment;
use App\Models\Faq;
use App\Models\HubBooking;
use App\Models\HubSpace;
use App\Models\LevelModule;
use App\Models\MediaAsset;
use App\Models\ModuleItem;
use App\Models\NotificationDelivery;
use App\Models\Payment;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\ProgrammeVersion;
use App\Models\PromoCode;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;
use App\Models\SessionAttendance;
use App\Models\TalentProfile;
use App\Models\Testimonial;
use App\Models\User;
use App\Models\Video;
use App\Models\WaitlistEntry;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * A list that runs more queries when it has more rows has an N+1 problem. Lazy loading is also forbidden in tests
 * (AppServiceProvider), but Laravel only notices that when two or more records are loaded together.
 */

/**
 * Adds `$count` more of everything, attached to one fixed programme and cohort.
 */
function growData(Programme $programme, Cohort $cohort, HubSpace $space, User $actor, int $count): void
{
    $version = (int) ProgrammeVersion::query()->where('programme_id', $programme->id)->max('version');

    for ($i = 0; $i < $count; $i++) {
        $student = userWithRole('student');
        $application = Application::factory()->create(['programme_id' => $programme->id, 'cohort_id' => $cohort->id, 'status' => ApplicationStatus::Enrolled]);
        $enrolment = Enrolment::query()->updateOrCreate(
            ['application_id' => $application->id],
            ['programme_id' => $programme->id, 'cohort_id' => $cohort->id, 'status' => EnrolmentStatus::Active, 'user_id' => $student->id, 'activated_at' => now()],
        );
        EnrolmentAssessment::query()->create(['enrolment_id' => $enrolment->id, 'completion_percent' => 95, 'average_grade' => 80, 'capstone_approved' => true, 'facilitator_recommended' => true]);

        // Learning content and a graded submission for the item and submission lists.
        $learningModule = LevelModule::query()->whereHas('level', fn ($q) => $q->where('programme_id', $programme->id))->firstOrFail();
        $task = ModuleItem::factory()->assignment()->create(['level_module_id' => $learningModule->id]);
        AssignmentSubmission::query()->create([
            'enrolment_id' => $enrolment->id, 'module_item_id' => $task->id, 'notes' => 'done', 'status' => SubmissionStatus::Graded,
            'is_late' => false, 'submitted_at' => now(), 'score' => 80, 'feedback' => 'ok', 'graded_at' => now(),
        ]);

        $session = ClassSession::factory()->past()->create(['cohort_id' => $cohort->id]);
        SessionAttendance::query()->create(['class_session_id' => $session->id, 'enrolment_id' => $enrolment->id, 'present' => true]);

        // Admissions queues, finance and scholarships.
        $waiting = Application::factory()->create(['programme_id' => $programme->id, 'cohort_id' => $cohort->id, 'status' => ApplicationStatus::AwaitingPayment]);
        $code = PromoCode::factory()->create();
        Payment::factory()->create(['application_id' => $waiting->id, 'promo_code_id' => $code->id]);
        Payment::factory()->transfer()->create(['application_id' => $waiting->id, 'status' => PaymentStatus::AwaitingVerification]);
        Application::factory()->create(['programme_id' => $programme->id, 'status' => ApplicationStatus::Paid]);
        $scholarship = Application::factory()->scholarship(Scholarship::factory()->create())->create(['programme_id' => $programme->id]);
        ScholarshipApplicationDetail::factory()->create(['application_id' => $scholarship->id]);

        $facilitator = userWithRole('instructor');
        CohortFacilitator::query()->create(['cohort_id' => $cohort->id, 'user_id' => $facilitator->id, 'role' => 'lead']);
        userWithRole('support');
        Cohort::factory()->create();
        Programme::factory()->create();
        ProgrammeVersion::query()->create(['programme_id' => $programme->id, 'version' => $version + $i + 1, 'snapshot' => []]);

        $media = MediaAsset::query()->create(['disk' => 'local', 'path' => 'uploads/t/'.Str::uuid().'.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 1, 'uploaded_by' => $actor->id]);
        Certificate::factory()->create(['programme_id' => $programme->id]);
        Certification::factory()->create();
        HubBooking::factory()->confirmed()->create(['space_id' => $space->id]);
        HubSpace::factory()->create();

        Storage::disk('local')->put($media->path, 'x');
        BlogPost::factory()->create(['cover_media_asset_id' => $media->id]);
        Testimonial::factory()->create();
        TalentProfile::factory()->create(['user_id' => $student->id]);
        CareerRole::factory()->create();
        Faq::factory()->create();
        Video::factory()->create(['status' => 'published', 'media_asset_id' => $media->id]);
        WaitlistEntry::factory()->create();

        $post = ClassroomPost::factory()->create(['cohort_id' => $cohort->id, 'author_id' => $actor->id, 'attachment_media_asset_id' => $media->id]);
        ClassroomLike::factory()->create(['classroom_post_id' => $post->id, 'user_id' => $student->id]);

        NotificationDelivery::factory()->create();
        $actor->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['title' => 't']]);
        DB::table('audit_logs')->insert(['id' => (string) Str::uuid7(), 'actor_id' => $actor->id, 'action' => 'test.event', 'created_at' => now(), 'updated_at' => now()]);
    }
}

function queriesFor(string $uri): int
{
    Cache::flush();
    // The signed-in user object must not carry relations loaded by an earlier request.
    auth()->guard('sanctum')->user()?->unsetRelations();
    DB::flushQueryLog();
    DB::enableQueryLog();

    test()->getJson($uri)->assertOk();

    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

test('no list, dashboard or report runs more queries as the data grows', function (): void {
    Notification::fake();
    Storage::fake('local');
    Storage::fake('public');
    $this->withoutMiddleware(ThrottleRequests::class);

    $actor = actingAsRole('super-admin');
    $programme = Programme::factory()->create();
    $cohort = Cohort::factory()->create(['programme_id' => $programme->id, 'status' => 'running', 'seats_total' => 500]);
    $space = HubSpace::factory()->create();
    $level = ProgrammeLevel::factory()->create(['programme_id' => $programme->id]);
    $module = LevelModule::factory()->create(['programme_level_id' => $level->id, 'is_published' => true]);
    growData($programme, $cohort, $space, $actor, 2);

    $adminUris = adminRoutes()
        ->filter(static fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true)
            && str_ends_with((string) $route->getName(), '.index'))
        ->map(static fn (RoutingRoute $route): string => str_replace(
            ['{cohort}', '{programme}', '{level}', '{module}'],
            [$cohort->id, $programme->id, $level->id, $module->id],
            '/'.$route->uri(),
        ).'?per_page=100')
        ->values()->all();

    $uris = [
        ...$adminUris,
        '/api/v1/admin/admissions/awaiting-payment',
        '/api/v1/admin/admissions/allocation-queue',
        '/api/v1/admin/dashboard',
        '/api/v1/admin/permission-matrix',
        '/api/v1/admin/notification-channels',
        '/api/v1/programmes', '/api/v1/blog', '/api/v1/testimonials', '/api/v1/talent', '/api/v1/careers/roles',
        '/api/v1/faqs', '/api/v1/videos', '/api/v1/hub', '/api/v1/home',
        ...array_map(static fn (string $r): string => "/api/v1/admin/reports/{$r}", [
            'conversion', 'completion', 'attendance', 'hub-occupancy', 'admissions-funnel', 'revenue', 'applicant-sources', 'learners-by-programme',
        ]),
    ];

    // Warm up anything cached once per process (permissions, settings lookups).
    foreach ($uris as $uri) {
        queriesFor($uri);
    }

    $before = [];

    foreach ($uris as $uri) {
        $before[$uri] = queriesFor($uri);
    }

    growData($programme, $cohort, $space, $actor, 4);

    $grown = [];

    foreach ($uris as $uri) {
        $after = queriesFor($uri);

        if ($after > $before[$uri]) {
            $grown[$uri] = "{$before[$uri]} -> {$after}";
        }
    }

    expect($grown)->toBe([]);
});
