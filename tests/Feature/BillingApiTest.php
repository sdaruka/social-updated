<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BillingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_and_transaction_endpoints_use_v1_contract_envelope(): void
    {
        $user = User::factory()->create();
        $plan = Plan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price' => 9.99,
            'features' => ['posts_per_month' => 10],
            'limits' => ['posts_per_month' => 10],
        ]);

        $order = Order::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'amount' => 9.99,
            'currency' => 'USD',
            'gateway' => 'stripe',
            'status' => 'paid',
        ]);

        $invoice = Invoice::create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'invoice_number' => 'INV-1001',
            'amount' => 9.99,
            'status' => 'paid',
            'issued_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $invoicesResponse = $this->getJson('/api/v1/invoices');
        $invoicesResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data',
                'meta' => ['current_page', 'last_page', 'total'],
            ]);

        $transactionsResponse = $this->getJson('/api/v1/transactions');
        $transactionsResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data',
                'meta' => ['current_page', 'last_page', 'total'],
            ]);

        $this->assertSame(1, $invoicesResponse->json('meta.total'));
        $this->assertSame(1, $transactionsResponse->json('meta.total'));
        $this->assertSame($invoice->id, data_get($invoicesResponse->json('data.0'), 'id'));
        $this->assertSame($order->id, data_get($transactionsResponse->json('data.0'), 'id'));
    }
}
