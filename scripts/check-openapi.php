<?php

declare(strict_types=1);

$path = __DIR__ . '/../openapi/openapi.yaml';

if (!is_file($path)) {
    fwrite(STDERR, "OpenAPI file missing: openapi/openapi.yaml\n");
    exit(1);
}

$contents = (string) file_get_contents($path);

$requiredSnippets = [
    'openapi:',
    'info:',
    'paths:',
    'components:',
    'SuccessEnvelope',
    'PaginatedEnvelope',
    'ErrorEnvelope',
    '/api/v1/health',
    '/api/v1/health/detailed',
    '/api/v1/auth/login',
    '/api/v1/inbox/ai-reply',
    '/api/v1/chat/{id}/send',
    '/api/v1/live/tiktok-rtmp',
    '/api/v1/admin/ai-settings',
    '/api/v1/invoices',
    '/api/v1/transactions',
];

foreach ($requiredSnippets as $snippet) {
    if (!str_contains($contents, $snippet)) {
        fwrite(STDERR, "OpenAPI validation failed: missing snippet '{$snippet}'\n");
        exit(1);
    }
}

echo "OpenAPI contract check passed.\n";
