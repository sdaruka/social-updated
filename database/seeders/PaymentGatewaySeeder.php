<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PaymentGatewaySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Razorpay (India)


        // Stripe (Global)
        DB::table('payment_gateways')->updateOrInsert(
            ['provider' => 'stripe'],
            [
                'key' => env('STRIPE_KEY', 'pk_test_12345'),
                'secret' => env('STRIPE_SECRET', 'sk_test_12345'),
                'mode' => 'sandbox',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        // PayPal (Global)
        DB::table('payment_gateways')->updateOrInsert(
            ['provider' => 'paypal'],
            [
                'key' => env('PAYPAL_SANDBOX_CLIENT_ID', 'sandbox_client_id'), // Client ID stored in 'key'
                'secret' => env('PAYPAL_SANDBOX_CLIENT_SECRET', 'sandbox_secret'), // Secret stored in 'secret'
                'mode' => 'sandbox',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
