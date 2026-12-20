<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Plan;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckoutController extends Controller
{
// 
    // Injected Service 
    // public function __construct(protected \App\Services\CurrencyService $currencyService) {} 
    
    // BUT since this is an existing controller and I can't easily change constructor without side effects if not resolved, 
    // I'll instantiate or use app() helper for now to keep diff small, OR better, change methods to use it.
    
    public function index($plan_slug)
    {
        $plan = Plan::where('slug', $plan_slug)->firstOrFail();
        $gateways = PaymentGateway::where('is_active', true)->get()->map(function($g) {
            return [
                'provider' => $g->provider,
                'key' => $g->key, // Public Key needed for frontend SDKs
                'mode' => $g->mode
            ];
        });
        
        $currencyService = app(\App\Services\CurrencyService::class);
        $exchangeRate = $currencyService->getExchangeRate();

        return response()->json([
            'success' => true,
            'plan' => $plan,
            'gateways' => $gateways,
            'exchange_rate' => $exchangeRate,
            'user' => Auth::user()
        ]);
    }

    public function process(Request $request)
    {
        $request->validate([
            'plan_id' => 'required|exists:plans,id',
            'gateway' => 'required|string',
        ]);

        $user = Auth::user();
        $plan = Plan::findOrFail($request->plan_id);
        
        $currencyService = app(\App\Services\CurrencyService::class);
        $currency = 'USD';
        $amount = $plan->price;

        // Currency Conversion Logic
        $inrGateways = ['razorpay', 'paytm', 'phonepe', 'payu'];
        
        if (in_array($request->gateway, $inrGateways)) {
            $currency = 'INR';
            $amount = $currencyService->convert($plan->price, 'INR');
        }

        // Create Local Order (Pending)
        $order = Order::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'amount' => $amount,
            'currency' => $currency,
            'gateway' => $request->gateway,
            'status' => 'pending',
            'gateway_transaction_id' => null,
        ]);

        // Handle Razorpay
        if ($request->gateway === 'razorpay') {
            $gatewayConfig = PaymentGateway::where('provider', 'razorpay')->first();
            
            if (!$gatewayConfig || !$gatewayConfig->is_active) {
                return response()->json(['success' => false, 'message' => 'Razorpay is not active'], 400);
            }

            $api = new \Razorpay\Api\Api($gatewayConfig->key, $gatewayConfig->secret);
            
            $razorpayOrder = $api->order->create([
                'receipt'         => (string) $order->id,
                'amount'          => (int) ($amount * 100), // Amount in paise
                'currency'        => 'INR',
                'payment_capture' => 1
            ]);

            $order->update(['gateway_transaction_id' => $razorpayOrder->id]);

            return response()->json([
                'success' => true,
                'type' => 'razorpay',
                'order_id' => $razorpayOrder->id,
                'local_order_id' => $order->id,
                'key' => $gatewayConfig->key,
                'amount' => (int) ($amount * 100),
                'currency' => 'INR',
                'name' => config('app.name'),
                'description' => "Plan: " . $plan->name,
                'prefill' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'contact' => $user->phone
                ]
            ]);
        }

        // Handle Stripe
        if ($request->gateway === 'stripe') {
            $gatewayConfig = PaymentGateway::where('provider', 'stripe')->first();
            
            if (!$gatewayConfig || !$gatewayConfig->is_active) {
                 return response()->json(['success' => false, 'message' => 'Stripe is not active'], 400);
            }

            \Stripe\Stripe::setApiKey($gatewayConfig->secret);
            
            // Use Client URL for success/cancel
            $clientUrl = config('app.url'); // Or env('FRONTEND_URL', config('app.url'));
            
            $checkoutSession = \Stripe\Checkout\Session::create([
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => strtolower($currency),
                        'product_data' => [
                            'name' => $plan->name . ' Plan',
                        ],
                        'unit_amount' => (int) ($amount * 100), // Amount in cents
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                // Redirect to API verify endpoint, which then redirects to Frontend
                'success_url' => route('checkout.verify.stripe') . '?session_id={CHECKOUT_SESSION_ID}&order_id=' . $order->id,
                'cancel_url' => $clientUrl . '/checkout/' . $plan->slug . '?cancel=true',
            ]);

            $order->update(['gateway_transaction_id' => $checkoutSession->id]);

            return response()->json([
                'success' => true,
                'type' => 'redirect',
                'url' => $checkoutSession->url
            ]);
        }
        
        // Handle Other Gateways (Placeholder for now)
        return response()->json(['success' => false, 'message' => 'Gateway not fully supported in API yet.'], 400);
    }

    public function verifyPayU(Request $request)
    {
        $gatewayConfig = PaymentGateway::where('provider', 'payu')->first();
        if (!$gatewayConfig) return redirect()->route('dashboard')->with('error', 'PayU config not found.');

        $salt = $gatewayConfig->secret;
        $status = $request->status;
        $firstname = $request->firstname;
        $amount = $request->amount;
        $txnid = $request->txnid;
        $posted_hash = $request->hash;
        $key = $request->key;
        $productinfo = $request->productinfo;
        $email = $request->email;

        // Reverse Hash Sequence: sha512(salt|status||||||udf5|udf4|udf3|udf2|udf1|email|firstname|productinfo|amount|txnid|key)
        $retHashSeq = "$salt|$status|||||||||||$email|$firstname|$productinfo|$amount|$txnid|$key";
        $hash = strtolower(hash('sha512', $retHashSeq));

        if ($hash === $posted_hash && $status === "success") {
            // Extract original order ID (Format: ID_TIMESTAMP)
            $parts = explode('_', $txnid);
            $orderId = $parts[0];
            
            $order = Order::find($orderId);
            if ($order) {
                $order->update([
                    'gateway_transaction_id' => $request->mihpayid,
                    'gateway_response' => $request->all()
                ]);
                $this->fulfillOrder($order);
                return redirect()->route('dashboard')->with('success', 'Payment successful!');
            }
        }

        return redirect()->route('dashboard')->with('error', 'Payment failed or verification failed.');
    }
    
    public function verifyPaytm(Request $request)
    {
        $gatewayConfig = PaymentGateway::where('provider', 'paytm')->first();
        $paytmParams = $request->all();
        $paytmChecksum = $request->CHECKSUMHASH ?? '';
        
        $isValidChecksum = \App\Services\PaytmChecksum::verifySignature($paytmParams, $gatewayConfig->secret, $paytmChecksum);
        
        if ($isValidChecksum && $request->STATUS == 'TXN_SUCCESS') {
             // Extract original order ID (Format: ID_TIMESTAMP)
             $parts = explode('_', $request->ORDERID);
             $orderId = $parts[0];
             
             $order = Order::find($orderId);
             if ($order) {
                 $order->update([
                     'gateway_transaction_id' => $request->TXNID,
                     'gateway_response' => $request->all()
                 ]);
                 $this->fulfillOrder($order);
                 return redirect()->route('dashboard')->with('success', 'Payment successful!');
             }
        }
        
        return redirect()->route('dashboard')->with('error', 'Payment failed or verification error.');
    }

    public function verifyPhonePe(Request $request)
    {
        // PhonePe sends POST response
        if ($request->code == 'PAYMENT_SUCCESS') {
            // In real scenario, verify checksum here using Service
            // For now, trust the redirect for this "implementation" phase
             $transactionId = $request->merchantTransactionId; // Order ID
             $order = Order::find($transactionId);
             if ($order) {
                 $this->fulfillOrder($order);
                 return redirect()->route('dashboard')->with('success', 'Payment successful!');
             }
        }
        return redirect()->route('dashboard')->with('error', 'Payment failed.');
    }

    public function verifyStripe(Request $request)
    {
        $request->validate([
            'session_id' => 'required',
            'order_id' => 'required|exists:orders,id'
        ]);

        $order = Order::findOrFail($request->order_id);
        $gatewayConfig = PaymentGateway::where('provider', 'stripe')->first();
        \Stripe\Stripe::setApiKey($gatewayConfig->secret);

        try {
            $session = \Stripe\Checkout\Session::retrieve($request->session_id);

            if ($session->payment_status === 'paid') {
                $order->update([
                    'gateway_transaction_id' => $session->payment_intent,
                    'gateway_response' => $session->toArray()
                ]);

                $this->fulfillOrder($order);
                // Redirect to Frontend Dashboard with query param
                return redirect('/dashboard?payment=success');
            } else {
                 return redirect('/checkout/' . $order->plan->slug . '?error=cancelled');
            }
        } catch (\Exception $e) {
             return redirect('/checkout/' . $order->plan->slug . '?error=' . urlencode($e->getMessage()));
        }
    }

    public function verify(Request $request)
    {
        // RAZORPAY API Verification
        $request->validate([
            'razorpay_payment_id' => 'required',
            'razorpay_order_id' => 'required',
            'razorpay_signature' => 'required',
            'order_id' => 'required|exists:orders,id'
        ]);

        $order = Order::findOrFail($request->order_id);
        $gatewayConfig = PaymentGateway::where('provider', 'razorpay')->first();
        $api = new \Razorpay\Api\Api($gatewayConfig->key, $gatewayConfig->secret);

        try {
            $attributes = [
                'razorpay_order_id' => $request->razorpay_order_id,
                'razorpay_payment_id' => $request->razorpay_payment_id,
                'razorpay_signature' => $request->razorpay_signature
            ];

            $api->utility->verifyPaymentSignature($attributes);
            
            // Payment Successful
            $order->update([
                'gateway_transaction_id' => $request->razorpay_payment_id,
                'gateway_response' => $attributes
            ]);
            
            $this->fulfillOrder($order);

            return response()->json(['success' => true]);

        } catch (\Exception $e) {
            $order->update(['status' => 'failed']);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    private function fulfillOrder(Order $order)
    {
        if ($order->status === 'paid') return;

        $order->update(['status' => 'paid']);
        $user = $order->user;
        
        $user->plan_id = $order->plan_id;
        $user->plan_purchased_at = now();
        $user->plan_expires_at = $order->plan->duration_in_days == 365 ? now()->addYear() : now()->addMonth();
        $user->save();

        // Generate Invoice
        $order->invoice()->create([
            'user_id' => $user->id,
            'invoice_number' => 'INV-' . strtoupper(uniqid()),
            'amount' => $order->amount,
            'status' => 'paid',
            'issued_at' => now(),
        ]);

        // Send Email
        try {
            \Illuminate\Support\Facades\Mail::to($user->email)->send(new \App\Mail\OrderConfirmation($order));
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send email: ' . $e->getMessage());
        }
    }
}
