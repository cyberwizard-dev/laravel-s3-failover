<?php

return [
    'driver' => 's3-failover',

    'disk' => env('S3_FAILOVER_DISK', 's3'),

    'primary' => env('S3_FAILOVER_PRIMARY_DISK', 's3-primary'),

    'fallback' => env('S3_FAILOVER_FALLBACK_DISK', 's3-staging'),

    'cache_key' => env('S3_FAILOVER_CACHE_KEY', 's3:unavailable'),

    'cooldown_seconds' => (int) env('S3_FAILOVER_COOLDOWN', 300),

    'route' => [
        'enabled' => env('S3_FAILOVER_ROUTE_ENABLED', true),
        'path' => env('S3_FAILOVER_ROUTE_PATH', '/storage/failover/download'),
        'name' => env('S3_FAILOVER_ROUTE_NAME', 'storage.failover.download'),
        'middleware' => ['signed'],
    ],

    'schedule' => [
        'enabled' => env('S3_FAILOVER_SCHEDULE_ENABLED', true),
        'cron' => env('S3_FAILOVER_SCHEDULE_CRON'),
        'every_minutes' => (int) env('S3_FAILOVER_SCHEDULE_MINUTES', 5),
        'without_overlapping' => (int) env('S3_FAILOVER_SCHEDULE_OVERLAP', 10),
        'on_one_server' => env('S3_FAILOVER_SCHEDULE_ONE_SERVER', true),
        'limit' => (int) env('S3_FAILOVER_SYNC_LIMIT', 200),
    ],
];
