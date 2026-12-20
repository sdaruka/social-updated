<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardAgainstUnsafeTestDatabase();
    }

    protected function guardAgainstUnsafeTestDatabase(): void
    {
        if (!app()->runningUnitTests()) {
            return;
        }

        if (!app()->environment('testing')) {
            throw new RuntimeException(sprintf(
                'Unsafe test environment: expected APP_ENV=testing, got "%s".',
                app()->environment()
            ));
        }

        $connection = (string) config('database.default');
        $database = config("database.connections.{$connection}.database");

        $unsafeDatabases = [
            'bhumisco_social',
        ];

        if (is_string($database) && in_array($database, $unsafeDatabases, true)) {
            throw new RuntimeException(sprintf(
                'Unsafe test database detected (%s/%s). Configure an isolated test database before running tests.',
                $connection,
                $database
            ));
        }
    }
}
