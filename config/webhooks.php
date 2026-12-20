<?php

return [
    'verify_signatures' => filter_var(env('WEBHOOKS_VERIFY_SIGNATURES', true), FILTER_VALIDATE_BOOLEAN),

    'platforms' => [
        'facebook' => [
            'secret' => env('FACEBOOK_APP_SECRET', env('FACEBOOK_CLIENT_SECRET')),
        ],
        'instagram' => [
            'secret' => env('INSTAGRAM_APP_SECRET', env('INSTAGRAM_CLIENT_SECRET')),
        ],
        'tiktok' => [
            'secret' => env('TIKTOK_WEBHOOK_SECRET', env('TIKTOK_CLIENT_SECRET')),
        ],
        'youtube' => [
            'secret' => env('YOUTUBE_WEBHOOK_SECRET'),
        ],
    ],
];
