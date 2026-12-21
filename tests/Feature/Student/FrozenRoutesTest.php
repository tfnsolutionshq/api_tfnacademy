<?php

declare(strict_types=1);

use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;

/*
| Stage 11 regression. The public, auth and /me routes were frozen when the student build began: nothing may be
| removed, renamed, re-pointed or lose a guard. The pinned table was taken from the code as it stood before any student
| work (the route files for these routes are byte-identical to that commit: `git diff 79a71ff -- routes/api routes/web.php`
| is empty). Admin, student and applicant routes have their own tests.
|
| To pin a deliberate change on purpose: PIN_PUBLIC_ROUTES=1 php artisan test --filter="public routes"
*/

/**
 * @return list<array{methods: list<string>, uri: string, name: string|null, middleware: list<string>}>
 */
function frozenTable(): array
{
    $rows = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        /** @var RouteDefinition $route */
        $uri = $route->uri();

        if (str_starts_with($uri, 'api/v1/admin') || str_starts_with($uri, 'api/v1/student') || str_starts_with($uri, 'api/v1/applicant')) {
            continue;
        }

        $methods = array_values(array_diff($route->methods(), ['HEAD']));
        $middleware = array_map(fn ($m) => is_string($m) ? $m : 'closure', $route->gatherMiddleware());
        sort($middleware);

        $rows[] = ['methods' => $methods, 'uri' => $uri, 'name' => $route->getName(), 'middleware' => $middleware];
    }

    usort($rows, fn (array $a, array $b) => [$a['uri'], $a['methods']] <=> [$b['uri'], $b['methods']]);

    return $rows;
}

test('the public routes are exactly the ones pinned before the student build', function (): void {
    $path = base_path('tests/Fixtures/public-routes.json');

    if (getenv('PIN_PUBLIC_ROUTES') === '1') {
        file_put_contents($path, json_encode(frozenTable(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    $pinned = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $now = json_decode(json_encode(frozenTable(), JSON_THROW_ON_ERROR), true);

    $key = fn (array $row): string => implode(',', $row['methods']).' '.$row['uri'];
    $pinnedByKey = collect($pinned)->keyBy($key);
    $nowByKey = collect($now)->keyBy($key);

    expect($nowByKey->keys()->diff($pinnedByKey->keys())->values()->all())->toBe([], 'a public route was added')
        ->and($pinnedByKey->keys()->diff($nowByKey->keys())->values()->all())->toBe([], 'a public route was removed or moved')
        ->and($now)->toBe($pinned);
    expect(count($pinned))->toBeGreaterThan(70);
});

test('the auth and me endpoints still sit behind the same guards', function (): void {
    foreach (['api/v1/auth/login' => 'POST', 'api/v1/auth/me' => 'GET', 'api/v1/me/notifications' => 'GET', 'api/v1/me/talent-consent' => 'PUT'] as $uri => $method) {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn (RouteDefinition $r) => $r->uri() === $uri && in_array($method, $r->methods(), true));

        expect($route)->not->toBeNull("{$method} {$uri} is gone");
    }

    $me = collect(Route::getRoutes()->getRoutes())->first(fn (RouteDefinition $r) => $r->uri() === 'api/v1/me/notifications')->gatherMiddleware();
    // The old notification list is not behind the student pass: it must keep working for every signed-in account.
    expect($me)->toContain('auth:sanctum')->not->toContain('can:student.access');
});
