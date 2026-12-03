<?php

declare(strict_types=1);

test('a listed origin passes the preflight and an unlisted one is not echoed back', function (): void {
    config(['cors.allowed_origins' => ['https://academy.example.com', 'http://localhost:5173']]);

    $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/v1/admin/cohorts', server: [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    $preflight('http://localhost:5173')->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');

    $preflight('https://evil.example.com')->assertHeaderMissing('Access-Control-Allow-Origin');
});
