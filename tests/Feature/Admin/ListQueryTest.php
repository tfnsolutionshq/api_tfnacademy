<?php

declare(strict_types=1);

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;

test('every admin list (index) endpoint goes through the shared list mechanism', function (): void {
    actingAsRole('super-admin');
    userWithRole('support');

    $lists = adminRoutes()->filter(
        static fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true)
            && str_ends_with((string) $route->getName(), '.index'),
    );

    expect($lists->pluck('uri')->all())->toContain(
        'api/v1/admin/activity', 'api/v1/admin/files', 'api/v1/admin/notifications', 'api/v1/admin/roles', 'api/v1/admin/staff',
        'api/v1/admin/programmes', 'api/v1/admin/programme-categories', 'api/v1/admin/certifications',
        'api/v1/admin/programmes/{programme}/versions', 'api/v1/admin/cohorts', 'api/v1/admin/facilitators',
        'api/v1/admin/cohorts/{cohort}/members', 'api/v1/admin/cohorts/{cohort}/sessions',
        'api/v1/admin/payments', 'api/v1/admin/promo-codes', 'api/v1/admin/requests', 'api/v1/admin/students',
        'api/v1/admin/certificates', 'api/v1/admin/certificates/ready',
        'api/v1/admin/hub/spaces', 'api/v1/admin/hub/bookings',
        'api/v1/admin/notification-templates', 'api/v1/admin/notification-deliveries',
        'api/v1/admin/content/blog', 'api/v1/admin/content/blog-categories', 'api/v1/admin/content/stories',
        'api/v1/admin/content/talent', 'api/v1/admin/content/careers', 'api/v1/admin/content/faqs',
        'api/v1/admin/content/videos', 'api/v1/admin/content/video-categories', 'api/v1/admin/cohorts/{cohort}/classroom/posts',
        'api/v1/admin/programmes/{programme}/levels/{level}/modules/{module}/items', 'api/v1/admin/assignments/submissions',
    );

    // One user calls every list several times, which exceeds the 120/minute admin limit.
    $this->withoutMiddleware(ThrottleRequests::class);

    foreach ($lists as $route) {
        [, $uri] = resolvedAdminRequest($route);

        $this->getJson("{$uri}?sort=__not_allowed__")->assertUnprocessable()->assertJsonValidationErrors(['sort']);
        $this->getJson("{$uri}?filter[__not_allowed__]=1")->assertUnprocessable()->assertJsonValidationErrors(['filter.__not_allowed__']);
        $this->getJson("{$uri}?per_page=101")->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
        $this->getJson("{$uri}?per_page=0")->assertUnprocessable();
        $this->getJson("{$uri}?page=0")->assertUnprocessable();

        $this->getJson("{$uri}?per_page=100&page=1")->assertOk()->assertJsonStructure(['data', 'meta' => ['current_page', 'per_page', 'total'], 'links']);
    }
});

test('pagination defaults to 15 and reports totals and links', function (): void {
    actingAsRole('super-admin');

    foreach (range(1, 20) as $i) {
        userWithRole('support', ['name' => sprintf('Person %02d', $i)]);
    }

    $response = $this->getJson('/api/v1/admin/staff')->assertOk();

    expect($response->json('data'))->toHaveCount(15)
        ->and($response->json('meta.per_page'))->toBe(15)
        ->and($response->json('meta.total'))->toBe(21)
        ->and($response->json('links.next'))->not->toBeNull();

    $page2 = $this->getJson('/api/v1/admin/staff?page=2')->assertOk();
    expect($page2->json('data'))->toHaveCount(6);

    // No overlap between pages (deterministic tie-breaker).
    $ids = array_merge($response->json('data.*.id'), $page2->json('data.*.id'));
    expect(array_unique($ids))->toHaveCount(21);
});

test('search drops percent signs typed by the user and multiple sorts are supported', function (): void {
    actingAsRole('super-admin');
    userWithRole('support', ['name' => 'Alpha One']);
    userWithRole('support', ['name' => 'Alpha Two']);

    // A bare "%" is treated as "no search term" rather than a match-everything wildcard.
    $this->getJson('/api/v1/admin/staff?q=%25')->assertOk();
    $this->getJson('/api/v1/admin/staff?q=Alpha')->assertOk()->assertJsonCount(2, 'data');

    $this->getJson('/api/v1/admin/staff?sort=name,-email')->assertOk();
    $this->getJson('/api/v1/admin/staff?sort=name,-secret')->assertUnprocessable();
});
