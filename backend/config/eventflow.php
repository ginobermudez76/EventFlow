<?php

return [
    'frontend_url' => env('EVENTFLOW_FRONTEND_URL', 'http://localhost:5173'),

    'cache' => [
        'store' => env('EVENTFLOW_CACHE_STORE', env('CACHE_STORE', 'redis')),
        'schema_version' => 'v1',
        'public_catalog_ttl' => (int) env('EVENTFLOW_CACHE_CATALOG_TTL', 60),
        'org_summary_ttl' => (int) env('EVENTFLOW_CACHE_SUMMARY_TTL', 45),
    ],

    'rate_limits' => [
        'store' => env('RATE_LIMIT_STORE', 'redis_rate_limit'),
        'public_fallback_store' => env('RATE_LIMIT_PUBLIC_FALLBACK_STORE', 'file'),
        'hmac_key' => env('RATE_LIMIT_HMAC_KEY') ?: env('APP_KEY', 'eventflow-rate-limit-fallback'),
        'groups' => [
            'login' => [
                'max_attempts' => (int) env('RL_LOGIN_MAX', 5),
                'ip_max_attempts' => (int) env('RL_LOGIN_IP_MAX', 20),
                'decay_seconds' => (int) env('RL_LOGIN_DECAY', 60),
                'fail_closed' => true,
            ],
            'register' => [
                'max_attempts' => (int) env('RL_REGISTER_MAX', 5),
                'ip_max_attempts' => (int) env('RL_REGISTER_IP_MAX', 15),
                'decay_seconds' => (int) env('RL_REGISTER_DECAY', 60),
                'fail_closed' => true,
            ],
            'refresh' => [
                'max_attempts' => (int) env('RL_REFRESH_MAX', 20),
                'decay_seconds' => (int) env('RL_REFRESH_DECAY', 60),
                'fail_closed' => true,
            ],
            'logout' => [
                'max_attempts' => (int) env('RL_LOGOUT_MAX', 20),
                'decay_seconds' => (int) env('RL_LOGOUT_DECAY', 60),
                'fail_closed' => true,
            ],
            'public_read' => [
                'max_attempts' => (int) env('RL_PUBLIC_MAX', 60),
                'fallback_max_attempts' => (int) env('RL_PUBLIC_FALLBACK_MAX', 15),
                'decay_seconds' => (int) env('RL_PUBLIC_DECAY', 60),
                'fail_closed' => false,
            ],
            'registration_write' => [
                'max_attempts' => (int) env('RL_REG_WRITE_MAX', 15),
                'decay_seconds' => (int) env('RL_REG_WRITE_DECAY', 60),
                'fail_closed' => true,
            ],
            'qr_issue' => [
                'max_attempts' => (int) env('RL_QR_ISSUE_MAX', 10),
                'decay_seconds' => (int) env('RL_QR_ISSUE_DECAY', 60),
                'fail_closed' => true,
            ],
            'attendance_checkin' => [
                'max_attempts' => (int) env('RL_CHECKIN_MAX', 30),
                'decay_seconds' => (int) env('RL_CHECKIN_DECAY', 60),
                'fail_closed' => true,
            ],
            'waitlist_promote' => [
                'max_attempts' => (int) env('RL_PROMOTE_MAX', 15),
                'decay_seconds' => (int) env('RL_PROMOTE_DECAY', 60),
                'fail_closed' => true,
            ],
        ],
    ],
];
