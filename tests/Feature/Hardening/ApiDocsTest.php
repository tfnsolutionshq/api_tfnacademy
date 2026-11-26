<?php

declare(strict_types=1);

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/**
 * The OpenAPI file is generated (`php artisan scramble:export --path=docs/openapi.json`), so this checks that the
 * generator can describe every API operation rather than comparing a committed file.
 */
test('every API operation appears in the generated documentation', function (): void {
    $document = app(Generator::class)(Scramble::getGeneratorConfig(Scramble::DEFAULT_API));
    $documented = [];

    foreach ($document['paths'] as $path => $operations) {
        foreach (array_keys($operations) as $method) {
            $documented[] = strtoupper((string) $method).' '.preg_replace('/\{[^}]+\}/', '{}', ltrim((string) $path, '/'));
        }
    }

    $expected = collect(Route::getRoutes()->getRoutes())
        ->filter(static fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(static fn (RoutingRoute $route): array => array_map(
            static fn (string $method): string => $method.' '.preg_replace('/\{[^}]+\}/', '{}', substr($route->uri(), strlen('api/v1/'))),
            array_values(array_diff($route->methods(), ['HEAD'])),
        ))
        ->unique()
        ->values()
        ->all();

    expect(count($expected))->toBeGreaterThan(200)
        ->and(array_values(array_diff($expected, $documented)))->toBe([]);
});
