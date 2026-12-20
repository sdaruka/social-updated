<?php

declare(strict_types=1);

$migrationDir = __DIR__ . '/../database/migrations';
$files = glob($migrationDir . '/*.php') ?: [];

$errors = [];
$intentMap = [];
$knownNoOpMigrations = [
    '2025_11_29_150503_update_media_table_for_processing.php',
    '2025_12_04_040022_change_avatar_to_text_in_social_accounts_table.php',
    '2025_12_06_023237_add_title_to_posts_table.php',
    '2026_02_01_124057_add_limits_to_plans_table.php',
    '2026_02_04_051307_add_ai_balance_to_users_table.php',
];

$knownDuplicateIntents = [
    'change_avatar_to_text_in_social_accounts_table.php',
    'add_title_to_posts_table.php',
    'add_limits_to_plans_table.php',
];

foreach ($files as $file) {
    $basename = basename($file);
    $content = file_get_contents($file) ?: '';

    $intent = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $basename);
    if ($intent === $basename) {
        $intent = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{4,6}_/', '', $basename);
    }

    $intentMap[$intent][] = $basename;

    $normalized = preg_replace('/\s+/', ' ', $content);

    if (preg_match('/function up\(\): void \{ Schema::table\(\'[^\']+\', function \(Blueprint \$table\) \{ \/\/ \}\); \}/', $normalized)) {
        if (!in_array($basename, $knownNoOpMigrations, true)) {
            $errors[] = "No-op migration detected (empty Schema::table in up): {$basename}";
        }
    }

    if (preg_match('/function up\\(\\): void \\{ \\s*\\/\\/ \\s*\\}/', $normalized)) {
        if (!in_array($basename, $knownNoOpMigrations, true)) {
            $errors[] = "No-op migration detected (empty up body): {$basename}";
        }
    }
}

foreach ($intentMap as $intent => $names) {
    if (count($names) > 1 && !in_array($intent, $knownDuplicateIntents, true)) {
        $errors[] = "Duplicate migration intent '{$intent}': " . implode(', ', $names);
    }
}

if ($errors !== []) {
    fwrite(STDERR, "Migration governance checks failed:\n");
    foreach ($errors as $error) {
        fwrite(STDERR, " - {$error}\n");
    }
    exit(1);
}

fwrite(STDOUT, "Migration governance checks passed.\n");
