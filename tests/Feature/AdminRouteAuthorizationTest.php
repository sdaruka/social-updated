<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminRouteAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_user_cannot_access_previously_unguarded_admin_routes(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));

        $plan = Plan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price' => 29.00,
            'duration_in_days' => 30,
        ]);
        $order = Order::create([
            'user_id' => User::query()->firstOrFail()->id,
            'plan_id' => $plan->id,
            'amount' => 29.00,
            'currency' => 'USD',
            'gateway' => 'stripe',
            'status' => 'pending',
        ]);

        $requests = [
            ['getJson', '/api/v1/admin/logs'],
            ['deleteJson', '/api/v1/admin/logs'],
            ['getJson', '/api/v1/admin/dashboard'],
            ['getJson', '/api/v1/admin/system-health'],
            ['getJson', '/api/v1/admin/live/whip-health'],
            ['getJson', '/api/v1/admin/payment-settings'],
            ['putJson', '/api/v1/admin/payment-settings', ['gateways' => []]],
            ['getJson', '/api/v1/admin/orders'],
            ['getJson', "/api/v1/admin/orders/{$order->id}"],
            ['getJson', '/api/v1/admin/posts'],
            ['getJson', '/api/v1/admin/search?q=ab'],
            ['postJson', '/api/v1/admin/social/facebook/test'],
            ['getJson', '/api/v1/admin/social/facebook/scopes'],
        ];

        foreach ($requests as $request) {
            [$method, $uri, $payload] = array_pad($request, 3, []);
            $this->{$method}($uri, $payload)->assertForbidden();
        }
    }

    public function test_admin_user_can_still_access_secured_admin_routes(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->getJson('/api/v1/admin/payment-settings')
            ->assertOk()
            ->assertJsonStructure(['gateways']);

        $this->getJson('/api/v1/admin/social/facebook/scopes')
            ->assertOk()
            ->assertJsonIsArray();
    }
}
