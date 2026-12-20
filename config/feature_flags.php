<?php

return [
    'default_enabled' => filter_var(env('FEATURE_FLAG_DEFAULT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'rollout_buckets' => (int) env('FEATURE_FLAG_ROLLOUT_BUCKETS', 100),
    'defaults' => [
        // 'viral_prediction' => false,
    ],
];
