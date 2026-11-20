<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;

test('health endpoint returns ok status and security headers', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));

    $response = $this->getJson('/api/v1/health');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => ['status', 'timestamp'],
        ])
        ->assertJsonPath('data.status', 'ok')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

test('unknown api route returns consistent 404 json envelope', function (): void {
    $response = $this->getJson('/api/v1/does-not-exist');

    $response->assertNotFound()
        ->assertJson([
            'message' => 'Resource not found.',
            'code' => 'NOT_FOUND',
        ]);
});
