<?php

return [
    'secret' => env('JWT_SECRET') ?: env('APP_KEY'),
    'algo' => 'HS256',
    'issuer' => env('JWT_ISSUER', env('APP_URL', 'http://localhost:8000')),
    'audience' => env('JWT_AUDIENCE', 'eventflow-spa'),
    'ttl_minutes' => (int) env('JWT_TTL', 60),
    'refresh_ttl_minutes' => (int) env('JWT_REFRESH_TTL', 20160),
];
