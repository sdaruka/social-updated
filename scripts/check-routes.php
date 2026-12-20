<?php

declare(strict_types=1);

use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\Route;

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$seen = [];
$errors = [];

/** @var IlluminateRoute $route */
foreach (Route::getRoutes()->getRoutes() as $route) {
    $uri = $route->uri();
    $methods = array_values(array_diff($route->methods(), ['HEAD']));

    foreach ($methods as $method) {
        $key = "{$method} {$uri}";
        if (isset($seen[$key])) {
            $errors[] = "Duplicate route detected: {$key} ({$seen[$key]} vs {$route->getActionName()})";
            continue;
        }

        $seen[$key] = $route->getActionName();
    }
}

if ($errors !== []) {
    fwrite(STDERR, "Route contract checks failed:\n");
    foreach ($errors as $error) {
        fwrite(STDERR, " - {$error}\n");
    }
    exit(1);
}

fwrite(STDOUT, "Route contract checks passed.\n");
