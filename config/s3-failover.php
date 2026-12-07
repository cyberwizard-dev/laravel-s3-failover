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
];
