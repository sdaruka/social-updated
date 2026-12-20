<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CheckoutSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_verify_another_users_razorpay_order(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $plan = Plan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price' => 19.00,
            'duration_in_days' => 30,
        ]);

        $order = Order::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'amount' => 19.00,
            'currency' => 'INR',
            'gateway' => 'razorpay',
            'gateway_transaction_id' => 'order_abc123',
            'status' => 'pending',
        ]);

        PaymentGateway::create([
            'provider' => 'razorpay',
            'key' => 'rzp_test_key',
            'secret' => 'rzp_test_secret',
            'mode' => 'sandbox',
            'is_active' => true,
        ]);

        Sanctum::actingAs($attacker);

        $this->postJson('/api/v1/checkout/verify/razorpay', [
            'razorpay_payment_id' => 'pay_123',
            'razorpay_order_id' => 'order_abc123',
            'razorpay_signature' => 'sig_123',
            'order_id' => $order->id,
        ])->assertNotFound();
    }

    public function test_user_cannot_verify_razorpay_order_with_mismatched_gateway_transaction_id(): void
    {
        $user = User::factory()->create();
        $plan = Plan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price' => 19.00,
            'duration_in_days' => 30,
        ]);

        $order = Order::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'amount' => 19.00,
            'currency' => 'INR',
            'gateway' => 'razorpay',
            'gateway_transaction_id' => 'order_expected',
            'status' => 'pending',
        ]);

        PaymentGateway::create([
            'provider' => 'razorpay',
            'key' => 'rzp_test_key',
            'secret' => 'rzp_test_secret',
            'mode' => 'sandbox',
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/checkout/verify/razorpay', [
            'razorpay_payment_id' => 'pay_123',
            'razorpay_order_id' => 'order_other',
            'razorpay_signature' => 'sig_123',
            'order_id' => $order->id,
        ])->assertStatus(422)
            ->assertJsonPath('success', false);
    }
}
