<?php

return [
    'kill_sleeping_enabled' => filter_var(env('DB_MAINT_KILL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'connection' => env('DB_MAINT_CONNECTION', env('DB_CONNECTION', 'mysql')),
    'sleep_seconds' => (int) env('DB_MAINT_SLEEP_SECONDS', 120),
    'target_user' => env('DB_MAINT_USER'),
    'target_database' => env('DB_MAINT_DATABASE'),
];
