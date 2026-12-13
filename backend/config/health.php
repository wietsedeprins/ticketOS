<?php

return [
    /*
    | Dependencies verified by GET /api/v1/health/ready. A failing critical
    | check returns HTTP 503 so load balancers stop routing traffic; a
    | failing non-critical check reports "degraded" with HTTP 200.
    */
    'checks' => [
        'database' => env('HEALTH_CHECK_DATABASE', true),
        'redis' => env('HEALTH_CHECK_REDIS', true),
        'storage' => env('HEALTH_CHECK_STORAGE', true),
    ],

    'critical' => array_values(array_filter(explode(',', (string) env('HEALTH_CRITICAL_CHECKS', 'database,redis')))),

    // Redis connections (config/database.php "redis") that must answer PING.
    'redis_connections' => array_values(array_filter(explode(',', (string) env('HEALTH_REDIS_CONNECTIONS', 'default,cache')))),

    'storage_disk' => env('HEALTH_STORAGE_DISK', env('FILESYSTEM_DISK', 'local')),
];
