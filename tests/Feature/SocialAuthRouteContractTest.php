<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SocialAuthRouteContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_social_callback_route_is_public_and_init_route_is_protected(): void
    {
        $callback = $this->findRoute('GET', 'api/v1/social-accounts/auth/callback/{provider}');
        $init = $this->findRoute('GET', 'api/v1/social-accounts/auth/init');

        $this->assertNotNull($callback);
        $this->assertNotNull($init);
        $this->assertNotContains('auth:sanctum', $callback->gatherMiddleware());
        $this->assertContains('auth:sanctum', $init->gatherMiddleware());
    }

    private function findRoute(string $method, string $uri): ?\Illuminate\Routing\Route
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (in_array($method, $route->methods(), true) && $route->uri() === $uri) {
                return $route;
            }
        }

        return null;
    }
}
