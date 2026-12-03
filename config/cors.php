<?php

/*
| Browser origins allowed to call this app: CORS_ALLOWED_ORIGINS (comma-separated), plus FRONTEND_URL.
| An origin is scheme + host + port, with no path or trailing slash.
| Set CORS headers here only: adding them in Apache or Nginx too sends them twice and browsers reject that.
*/

$origins = [
    env('FRONTEND_URL', 'http://localhost:3000'),
    ...explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
];

return [

    'paths' => ['*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique(array_filter(array_map(
        static fn (?string $origin): string => rtrim(trim((string) $origin), '/'),
        $origins,
    )))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // Lets the front end read the filename of a downloaded file.
    'exposed_headers' => ['Content-Disposition'],

    'max_age' => 3600,

    'supports_credentials' => true,

];
