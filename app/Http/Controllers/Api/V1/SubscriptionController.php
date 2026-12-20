<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PaymentGateway;

class SubscriptionController extends Controller
{
    /**
     * Get the billing portal URL.
     */
    public function portal(Request $request)
    {
        $user = $request->user();

        // Check if user has a Stripe subscription
        if ($user->subscription && $user->subscription->stripe_subscription_id) {
            $gatewayConfig = PaymentGateway::where('provider', 'stripe')->first();
            if ($gatewayConfig && $gatewayConfig->is_active) {
                \Stripe\Stripe::setApiKey($gatewayConfig->secret);

                try {
                    $session = \Stripe\BillingPortal\Session::create([
                        'customer' => $user->stripe_id, // Assuming user has stripe_id or similar
                        'return_url' => config('app.frontend_url') . '/account',
                    ]);

                    return response()->json([
                        'success' => true,
                        'url' => $session->url
                    ]);
                } catch (\Exception $e) {
                    return response()->json(['success' => false, 'message' => 'Could not create portal session.'], 400);
                }
            }
        }

        // For other gateways or no subscription, perhaps redirect to a simple history page or show a message
        // Since we don't have a portal for Razorpay/Paypal implemented yet in this context, 
        // we might just return a message or a local route.

        return response()->json([
            'success' => false,
            'message' => 'Billing portal not available for your payment method.'
        ], 400);
    }
}
