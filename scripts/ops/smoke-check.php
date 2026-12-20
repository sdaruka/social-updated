<?php

/**
 * Publio CI/Ops Smoke Check Script
 * 
 * This script is intended to be run in a CI/CD pipeline after deployment 
 * to verify the health of the application.
 */

$baseUrl = getenv('APP_URL') ?: 'http://localhost';
$apiUrl = rtrim($baseUrl, '/') . '/api/v1';

echo "🚀 Starting Smoke Check for: $baseUrl\n";

$checks = [
    'Basic Health' => "$apiUrl/health",
    'Detailed Health' => "$apiUrl/health/detailed",
];

$failedCount = 0;

foreach ($checks as $name => $url) {
    echo "🔍 Checking $name... ";

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200) {
        echo "✅ OK (200)\n";
    } elseif ($httpCode === 503) {
        echo "⚠️  DEGRADED ($httpCode) - Subsystem issues detected.\n";
        echo "   Response: $response\n";
        // We might choose to fail or just warn for 503
    } else {
        echo "❌ FAILED ($httpCode)\n";
        echo "   Response: $response\n";
        $failedCount++;
    }
}

if ($failedCount > 0) {
    echo "\n⛔ Smoke check failed with $failedCount errors.\n";
    exit(1);
}

echo "\n💚 Smoke check passed successfully!\n";
exit(0);
