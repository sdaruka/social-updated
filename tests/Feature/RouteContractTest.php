<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_routes_are_unique_and_canonicalized_to_v1(): void
    {
        $invoicesIndex = $this->matchingRoutes('GET', 'api/v1/invoices');
        $invoicesShow = $this->matchingRoutes('GET', 'api/v1/invoices/{id}');
        $transactions = $this->matchingRoutes('GET', 'api/v1/transactions');

        $this->assertCount(1, $invoicesIndex);
        $this->assertCount(1, $invoicesShow);
        $this->assertCount(1, $transactions);
        $this->assertStringContainsString('Api\\V1\\TransactionController@index', $transactions[0]->getActionName());
    }

    public function test_admin_payment_settings_route_is_unique(): void
    {
        $routeMatches = $this->matchingRoutes('GET', 'api/v1/admin/payment-settings');
        $this->assertCount(1, $routeMatches);
    }

    public function test_posts_create_route_enforces_plan_limit_middleware(): void
    {
        $postRoutes = $this->matchingRoutes('POST', 'api/v1/posts');
        $this->assertCount(1, $postRoutes);

        $middleware = $postRoutes[0]->gatherMiddleware();
        $this->assertContains('plan_limit:posts_per_month', $middleware);
    }

    public function test_detailed_health_route_is_unique_and_public(): void
    {
        $routes = $this->matchingRoutes('GET', 'api/v1/health/detailed');
        $this->assertCount(1, $routes);

        $middleware = $routes[0]->gatherMiddleware();
        $this->assertNotContains('auth:sanctum', $middleware);
    }

    /**
     * @return array<int, \Illuminate\Routing\Route>
     */
    private function matchingRoutes(string $method, string $uri): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            static fn ($route) => in_array($method, $route->methods(), true) && $route->uri() === $uri
        ));
    }
}
