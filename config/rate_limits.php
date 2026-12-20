<?php

return [
    'api_per_tenant' => (int) env('TENANT_RATE_LIMIT', 100),
    'decay_minutes' => (int) env('TENANT_RATE_LIMIT_DECAY', 1),
];
