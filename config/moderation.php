<?php

return [
    'enable_heuristics' => filter_var(env('MODERATION_ENABLE_HEURISTICS', true), FILTER_VALIDATE_BOOLEAN),
    'max_links' => (int) env('MODERATION_MAX_LINKS', 2),
];
