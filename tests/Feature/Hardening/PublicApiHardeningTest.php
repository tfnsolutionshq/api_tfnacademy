<?php

declare(strict_types=1);

use App\Actions\Payments\GeneratePaymentReceiptPdf;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Payment;
use App\Services\Storage\ApplicationDocumentStorage;
use App\Services\Storage\CareerCvStorage;
use Database\Seeders\BlogSeeder;
use Database\Seeders\CareerRoleSeeder;
use Database\Seeders\HubSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\SiteSlotSeeder;
use Database\Seeders\TalentProfileSeeder;
use Database\Seeders\TestimonialSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

test('route inventory ensures every non-webhook public POST is throttled, public forms enforce honeypot, and no unguarded admin routes exist', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes());

    $webhookExempt = ['api.v1.webhooks.paystack'];
    $publicFormRoutes = [
        'api.v1.kids.registrations.store',
        'api.v1.contact.store',
        'api.v1.corporate.requests.store',
        'api.v1.consultations.store',
        'api.v1.careers.applications.store',
        'api.v1.applications.store',
        'api.v1.hub.bookings.store',
        'applicant.waitlist.store',
    ];

    $apiV1Routes = $routes->filter(
        static fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/')
    );

    expect($apiV1Routes->isNotEmpty())->toBeTrue();

    foreach ($apiV1Routes as $route) {
        $uri = $route->uri();
        $name = (string) ($route->getName() ?? '');
        $methods = $route->methods();
        $middlewares = $route->gatherMiddleware();

        // The one deliberate exception: private-file downloads are authorised by a short-lived signed URL bound to the
        // requesting user (see FileDownloadController), because <img>/<a> tags cannot send a bearer token.
        if ($name === 'admin.files.download') {
            expect($middlewares)->toContain('signed')
                ->and(collect($middlewares)->contains(static fn (string $mw): bool => str_starts_with($mw, 'throttle:')))->toBeTrue();

            continue;
        }

        if (str_starts_with($uri, 'api/v1/admin')) {
            $hasSanctum = in_array('auth:sanctum', $middlewares, true);
            $hasPermission = collect($middlewares)->contains(
                static fn (string $mw): bool => str_starts_with($mw, 'can:') || str_starts_with($mw, 'permission:')
            );

            expect($hasSanctum)->toBeTrue("Admin route [{$uri}] must require auth:sanctum")
                ->and($hasPermission)->toBeTrue("Admin route [{$uri}] must require a permission middleware");
        }

        if (in_array('POST', $methods, true) && ! in_array($name, $webhookExempt, true)) {
            $hasThrottle = collect($middlewares)->contains(
                static fn (string $mw): bool => str_starts_with($mw, 'throttle:')
            );

            expect($hasThrottle)->toBeTrue("Public POST route [{$uri}] ({$name}) is missing a throttle middleware.");
        }

        if (in_array($name, $publicFormRoutes, true)) {
            expect(in_array('honeypot', $middlewares, true))
                ->toBeTrue("Public form route [{$uri}] ({$name}) must enforce honeypot middleware.")
                ->and(in_array('throttle:public-form', $middlewares, true))
                ->toBeTrue("Public form route [{$uri}] ({$name}) must use throttle:public-form.");
        }
    }
});

test('public list and aggregate endpoints execute bounded queries without N+1 explosions', function (): void {
    $this->seed([
        SettingSeeder::class,
        ProgrammeSeeder::class,
        TalentProfileSeeder::class,
        BlogSeeder::class,
        CareerRoleSeeder::class,
        TestimonialSeeder::class,
        HubSeeder::class,
        SiteSlotSeeder::class,
    ]);

    $assertions = [
        '/api/v1/programmes' => 10,
        '/api/v1/blog' => 5,
        '/api/v1/talent' => 5,
        '/api/v1/careers/roles' => 4,
        '/api/v1/hub' => 8,
        '/api/v1/site/slots' => 4,
        '/api/v1/home' => 15,
    ];

    foreach ($assertions as $uri => $maxQueries) {
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->getJson($uri)->assertOk();

        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($queryCount)->toBeLessThanOrEqual($maxQueries, "Endpoint {$uri} executed {$queryCount} queries (max {$maxQueries}).");
    }
});

test('private uploads and payment receipts are stored on private disk and never on the public disk', function (): void {
    $this->seed(SettingSeeder::class);

    Storage::fake('local');
    Storage::fake('public');

    $docPath = app(ApplicationDocumentStorage::class)->store(
        UploadedFile::fake()->create('transcript.pdf', 100, 'application/pdf')
    );

    $cvPath = app(CareerCvStorage::class)->store(
        UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf')
    );

    $cohort = Cohort::factory()->create();
    $application = Application::factory()->create(['cohort_id' => $cohort->id]);
    $payment = Payment::factory()->paid()->create(['application_id' => $application->id]);
    $receiptPath = app(GeneratePaymentReceiptPdf::class)->handle($payment);

    Storage::disk('local')->assertExists($docPath);
    Storage::disk('local')->assertExists($cvPath);
    Storage::disk('local')->assertExists($receiptPath);

    Storage::disk('public')->assertMissing($docPath);
    Storage::disk('public')->assertMissing($cvPath);
    Storage::disk('public')->assertMissing($receiptPath);
});
