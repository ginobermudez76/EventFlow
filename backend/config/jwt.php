<?php

return [
    'secret' => env('JWT_SECRET') ?: env('APP_KEY'),
    'algo' => 'HS256',
    'issuer' => env('JWT_ISSUER', env('APP_URL', 'http://localhost:8000')),
    'audience' => env('JWT_AUDIENCE', 'eventflow-spa'),
    'ttl_minutes' => (int) env('JWT_TTL', 60),
    'refresh_ttl_minutes' => (int) env('JWT_REFRESH_TTL', 20160),
    'refresh_cookie_name' => env('JWT_REFRESH_COOKIE_NAME', 'eventflow_refresh'),
    'refresh_cookie_domain' => env('JWT_REFRESH_COOKIE_DOMAIN'),
    'refresh_cookie_secure' => (bool) env('JWT_REFRESH_COOKIE_SECURE', env('APP_ENV') === 'production'),
    'refresh_cookie_same_site' => env('JWT_REFRESH_COOKIE_SAME_SITE', 'lax'),
];
