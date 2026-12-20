<?php
/**
 * Emergency cache clearing script.
 * Bypasses all Laravel routing and middleware.
 * DELETE THIS FILE after use!
 */

$basePath = dirname(__DIR__);
$results = [];

// 1. Delete cached config
$configCache = $basePath . '/bootstrap/cache/config.php';
if (file_exists($configCache)) {
    unlink($configCache);
    $results[] = "✅ Deleted config cache: bootstrap/cache/config.php";
} else {
    $results[] = "ℹ️ No config cache found (config.php)";
}

// 2. Delete cached routes (check multiple possible filenames)
$routeFiles = glob($basePath . '/bootstrap/cache/routes-v*.php');
if ($routeFiles) {
    foreach ($routeFiles as $rf) {
        unlink($rf);
        $results[] = "✅ Deleted route cache: " . basename($rf);
    }
} else {
    $results[] = "ℹ️ No route cache found";
}

// 3. Delete cached services
$servicesCache = $basePath . '/bootstrap/cache/services.php';
if (file_exists($servicesCache)) {
    unlink($servicesCache);
    $results[] = "✅ Deleted services cache: bootstrap/cache/services.php";
} else {
    $results[] = "ℹ️ No services cache found";
}

// 4. Delete cached packages
$packagesCache = $basePath . '/bootstrap/cache/packages.php';
if (file_exists($packagesCache)) {
    unlink($packagesCache);
    $results[] = "✅ Deleted packages cache: bootstrap/cache/packages.php";
} else {
    $results[] = "ℹ️ No packages cache found";
}

// 5. Delete cached events
$eventsCache = $basePath . '/bootstrap/cache/events.php';
if (file_exists($eventsCache)) {
    unlink($eventsCache);
    $results[] = "✅ Deleted events cache: bootstrap/cache/events.php";
} else {
    $results[] = "ℹ️ No events cache found";
}

// 6. Show current .env TRIAL_EXPIRES_AT value
$envFile = $basePath . '/.env';
if (file_exists($envFile)) {
    $envContent = file_get_contents($envFile);
    if (preg_match('/TRIAL_EXPIRES_AT\s*=\s*"?([^"\n]+)"?/', $envContent, $m)) {
        $results[] = "📋 Current TRIAL_EXPIRES_AT = " . trim($m[1]);
    } else {
        $results[] = "⚠️ TRIAL_EXPIRES_AT not found in .env file!";
    }
} else {
    $results[] = "⚠️ .env file not found!";
}

// 7. Check if license.json exists
$licenseFile = $basePath . '/storage/app/system/license.json';
if (file_exists($licenseFile)) {
    $results[] = "📋 License file exists: storage/app/system/license.json";
} else {
    $results[] = "⚠️ No license file found (storage/app/system/license.json)";
}

// Output results
header('Content-Type: text/html; charset=utf-8');
echo "<h2>Laravel Cache Clear Results</h2>";
echo "<pre style='font-size:16px; line-height:1.8;'>";
foreach ($results as $r) {
    echo $r . "\n";
}
echo "\n🕐 Time: " . date('Y-m-d H:i:s') . "\n";
echo "</pre>";
echo "<p style='color:red; font-weight:bold;'>⚠️ DELETE this file (public/clear-cache.php) after use!</p>";
echo "<p><a href='/'>← Go to Homepage</a></p>";
