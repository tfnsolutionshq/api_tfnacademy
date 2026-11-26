<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Setting;
use App\Models\TalentProfile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

function switchSetting(string $key, bool $on): void
{
    Setting::query()->updateOrCreate(['key' => $key], ['value' => $on ? 'true' : 'false', 'type' => 'boolean', 'is_public' => false]);
}

test('a switched-off feature closes its public endpoints, and switching it on reopens them', function (string $flag, array $requests): void {
    switchSetting("features.{$flag}", false);

    foreach ($requests as [$method, $url]) {
        $this->json($method, $url)->assertNotFound()->assertJsonPath('code', 'FEATURE_DISABLED');
    }

    switchSetting("features.{$flag}", true);

    foreach ($requests as [$method, $url]) {
        expect($this->json($method, $url)->json('code'))->not->toBe('FEATURE_DISABLED', "{$method} {$url}");
    }
})->with([
    'hub' => ['hub', [['GET', '/api/v1/hub'], ['GET', '/api/v1/hub/spaces'], ['GET', '/api/v1/hub/spaces/x'], ['POST', '/api/v1/hub/quote'], ['POST', '/api/v1/hub/bookings']]],
    'talent' => ['talent', [['GET', '/api/v1/talent'], ['GET', '/api/v1/talent/t1'], ['POST', '/api/v1/consultations']]],
    'careers' => ['careers', [['GET', '/api/v1/careers/roles'], ['GET', '/api/v1/careers/roles/x'], ['POST', '/api/v1/careers/applications']]],
    'kids' => ['kids', [['GET', '/api/v1/kids'], ['POST', '/api/v1/kids/registrations']]],
    'corporate' => ['corporate', [['GET', '/api/v1/corporate'], ['POST', '/api/v1/corporate/requests']]],
]);

test('every route of a flagged module carries its flag', function (): void {
    $expected = [
        'api.v1.hub.' => 'hub', 'api.v1.talent.' => 'talent', 'api.v1.consultations.' => 'talent',
        'api.v1.careers.' => 'careers', 'api.v1.kids.' => 'kids', 'api.v1.corporate.' => 'corporate',
        'admin.hub.' => 'hub', 'admin.content.careers.' => 'careers', 'admin.content.talent.' => 'talent',
    ];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        /** @var RoutingRoute $route */
        $name = (string) $route->getName();

        foreach ($expected as $prefix => $flag) {
            // Withdrawing talent consent must always be possible.
            if (str_starts_with($name, $prefix) && $name !== 'admin.content.talent.consent') {
                expect($route->gatherMiddleware())->toContain("feature:{$flag}");
            }
        }
    }
});

test('admin routes of a switched-off feature are closed, but existing inbox requests stay readable', function (): void {
    actingAsRole('super-admin');
    $this->postJson('/api/v1/contact', [])->assertUnprocessable();

    foreach (['hub', 'talent', 'careers'] as $flag) {
        switchSetting("features.{$flag}", false);
    }

    foreach (['hub/overview', 'hub/bookings', 'content/talent', 'content/careers'] as $path) {
        $this->getJson("/api/v1/admin/{$path}")->assertNotFound()->assertJsonPath('code', 'FEATURE_DISABLED');
    }

    $this->getJson('/api/v1/admin/requests')->assertOk();
    $this->getJson('/api/v1/admin/content/blog')->assertOk();
});

test('guests and unpermitted staff are refused before the flag is considered', function (): void {
    switchSetting('features.hub', false);

    $this->getJson('/api/v1/admin/hub/overview')->assertUnauthorized();

    actingAsRole('finance-officer');
    $this->getJson('/api/v1/admin/hub/overview')->assertForbidden();
});

test('a student can still withdraw consent while talent is off', function (): void {
    $student = userWithRole('student');
    TalentProfile::factory()->create(['user_id' => $student->id]);
    switchSetting('features.talent', false);
    Sanctum::actingAs($student, ['*']);

    $this->putJson('/api/v1/me/talent-consent', ['consent' => false])->assertOk()->assertJsonPath('data.consent', false);
});

test('turning hub off through the settings endpoint empties the home teaser at once and publishes the flag', function (): void {
    $this->getJson('/api/v1/home')->assertOk()->assertJsonPath('data.hub_teaser.currency', 'NGN');
    $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('data.features.hub', true);

    actingAsRole('super-admin');
    $this->putJson('/api/v1/admin/settings', ['features' => ['hub' => false]])->assertOk();

    $this->getJson('/api/v1/home')->assertOk()->assertJsonPath('data.hub_teaser', null);
    $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('data.features.hub', false);
});

test('paystack off stops new online checkouts only', function (): void {
    $application = Application::factory()->create([
        'status' => ApplicationStatus::Submitted,
        'cohort_id' => Cohort::factory(),
    ]);
    $url = "/api/v1/applications/{$application->reference}/payments";
    switchSetting('integrations.paystack', false);

    $this->postJson($url, ['method' => 'online', 'email' => $application->email])->assertConflict();
    expect($application->payments()->count())->toBe(0);

    $response = $this->postJson($url, ['method' => 'transfer', 'email' => $application->email]);
    expect((string) $response->json('message'))->not->toContain('Online payment is not available');
});

test('integrations show switches and whether they are configured, never credentials', function (): void {
    config(['tfn.paystack.secret_key' => 'sk_test_verysecret']);
    actingAsRole('super-admin');
    $this->putJson('/api/v1/admin/settings', ['integrations' => ['zoom' => true]])->assertOk()->assertJsonPath('data.integrations.zoom', true);

    $response = $this->getJson('/api/v1/admin/integrations')->assertOk();
    $byKey = collect($response->json('data.integrations'))->keyBy('key');

    expect($byKey['paystack']['configured'])->toBeTrue()
        ->and($byKey['paystack']['enabled'])->toBeTrue()
        ->and($byKey['zoom']['enabled'])->toBeTrue()
        ->and($byKey['whatsapp']['configured'])->toBeFalse()
        ->and($response->getContent())->not->toContain('verysecret');

    actingAsRole('support');
    $this->getJson('/api/v1/admin/integrations')->assertForbidden();
});

test('a role created or changed through the matrix takes effect on the next request', function (): void {
    $owner = actingAsRole('super-admin');
    $roleId = (string) $this->postJson('/api/v1/admin/roles', ['name' => 'analyst'])->assertCreated()->json('data.id');
    $analyst = userWithRole('analyst');

    Sanctum::actingAs($analyst, ['*']);
    $this->getJson('/api/v1/admin/reports/conversion')->assertForbidden();

    Sanctum::actingAs($owner, ['*']);
    $this->putJson("/api/v1/admin/roles/{$roleId}/matrix", ['levels' => ['reports' => 'read']])->assertOk();

    Sanctum::actingAs($analyst->fresh(), ['*']);
    $this->getJson('/api/v1/admin/reports/conversion')->assertOk();
});
