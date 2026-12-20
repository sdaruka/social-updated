<?php

return [
    'url' => env('WOOCOMMERCE_URL'),
    'consumer_key' => env('WOOCOMMERCE_CONSUMER_KEY'),
    'consumer_secret' => env('WOOCOMMERCE_CONSUMER_SECRET'),
    'version' => env('WOOCOMMERCE_API_VERSION', 'wc/v3'),
    'timeout' => (int) env('WOOCOMMERCE_TIMEOUT', 15),
];
