<?php

namespace Tests\Feature;

use Tests\TestCase;

class PostLifecycleTest extends TestCase
{
    public function test_retry_requires_authentication(): void
    {
        $this->postJson('/api/v1/posts/999/retry')->assertUnauthorized();
    }
}
