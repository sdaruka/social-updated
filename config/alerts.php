<?php

return [
    'channels' => array_values(array_filter(array_map('trim', explode(',', (string) env('ALERT_CHANNELS', 'log'))))),
    'email_recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('ALERT_EMAILS', ''))))),
    'cache_ttl_minutes' => (int) env('ALERT_CACHE_TTL_MINUTES', 15),
];
