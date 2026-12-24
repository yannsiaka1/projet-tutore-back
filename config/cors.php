<?php

// Domaines du frontend, séparés par des virgules (variable FRONTEND_URL)
$frontendUrls = array_filter(array_map(
    static fn (string $url) => rtrim(trim($url), '/'),
    explode(',', (string) env('FRONTEND_URL', ''))
));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique([
        'http://localhost:5173',
        'http://127.0.0.1:5173',
        ...$frontendUrls,
    ])),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Authorization'],

    'max_age' => 0,

    'supports_credentials' => false,
];
