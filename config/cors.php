<?php

$gameClientOrigin = rtrim((string) env('GAME_CLIENT_ORIGIN', ''), '/');

return [
    // Only the browser game reads answers from another origin; its request carries the website session cookie.
    'paths' => ['game/ticket'],
    'allowed_methods' => ['POST'],
    'allowed_origins' => $gameClientOrigin === '' ? [] : [$gameClientOrigin],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Content-Type'],
    'exposed_headers' => ['Retry-After'],
    'max_age' => 0,
    'supports_credentials' => true,
];
