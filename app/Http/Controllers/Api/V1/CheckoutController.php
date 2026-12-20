<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\BillingOrderPaid;
use App\Events\BillingPaymentFailed;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Plan;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Mail\OrderConfirmation;

class CheckoutController extends Controller
{
    /**
     * Get checkout data for a plan.
     */
    public function index($plan_slug)
    {
        $plan = Plan::where('slug', $plan_slug)->firstOrFail();

        // Detect user's country using location service
        try {
            $userCountry = app('location')->get(request()->ip())?->countryCode ?? 'IN';
        } catch (\Exception $e) {
            $userCountry = 'IN'; // Default to IN if geolocation fails
        }

        // Get active gateways
        $allGateways = PaymentGateway::where('is_active', true)->get();

        // Filter gateways based on country
        $gateways = $allGateways->filter(function ($gateway) use ($userCountry) {
            // Show Razorpay only for India
            if (in_array($gateway->provider, ['razorpay', 'paytm', 'phonepe', 'payu'])) {
                return $userCountry === 'IN';
            }
            // Show PayPal and Stripe for international users only (Non-India)
            if (in_array($gateway->provider, ['paypal', 'stripe'])) {
                return $userCountry !== 'IN';
            }

            // Show other gateways (if any) for all
            return true;
        })->map(function ($g) {
            return [
                'provider' => $g->provider,
                'key' => $g->key,
                'mode' => $g->mode
            ];
        })->values();

        $currencyService = app(\App\Services\CurrencyService::class);
        $exchangeRate = $currencyService->getExchangeRate();

        return response()->json([
            'success' => true,
            'plan' => $plan,
            'gateways' => $gateways,
            'exchange_rate' => $exchangeRate,
            'user_country' => $userCountry
        ]);
    }

    /**
     * Process checkout and create session/order.
     */
    public function process(Request $request)
    {
        $request->validate([
            'plan_id' => 'required|exists:plans,id',
            'gateway' => 'required|string',
        ]);

        $user = Auth::user();
        $plan = Plan::findOrFail($request->plan_id);

        // Determine currency and amount
        [$currency, $amount] = $this->calculateAmount($request->gateway, (float) $plan->price);

        // Create order
        $order = Order::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'amount' => $amount,
            'currency' => $currency,
            'gateway' => $request->gateway,
            'status' => 'pending',
        ]);

        // Route to appropriate gateway handler
        return match ($request->gateway) {
            'razorpay' => $this->processRazorpay($order, $plan, $user, $amount),
            'stripe' => $this->processStripe($order, $plan, $currency, $amount),
            'paypal' => $this->processPaypal($order, $plan, $currency, $amount),
            default => response()->json(['success' => false, 'message' => 'Gateway not supported in API.'], 400),
        };
    }

    /**
     * Calculate currency and amount based on gateway.
     */
    private function calculateAmount(string $gateway, float $planPrice): array
    {
        // Get user country from request IP, default to US if unavailable. 
        // This mirrors the logic in the index() method.
        try {
            $userCountry = app('location')->get(request()->ip())?->countryCode ?? 'IN';
        } catch (\Exception $e) {
            $userCountry = 'IN';
        }

        // If the user's country is India, always charge in INR for all gateways (including PayPal domestic)
        if ($userCountry === 'IN') {
            $currencyService = app(\App\Services\CurrencyService::class);
            return ['INR', $currencyService->convert($planPrice, 'INR')];
        }

        // Otherwise charge in USD natively
        return ['USD', $planPrice];
    }

    /**
     * Process Razorpay payment.
     */
    private function processRazorpay(Order $order, Plan $plan, $user, float $amount): \Illuminate\Http\JsonResponse
    {
        $gatewayConfig = PaymentGateway::where('provider', 'razorpay')->first();

        if (!$gatewayConfig || !$gatewayConfig->is_active) {
            return response()->json(['success' => false, 'message' => 'Razorpay is not active'], 400);
        }

        $api = new \Razorpay\Api\Api($gatewayConfig->key, $gatewayConfig->secret);
        $razorpayOrder = $api->order->create([
            'receipt' => (string) $order->id,
            'amount' => (int) ($amount * 100),
            'currency' => 'INR',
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
            'description' => "Plan: " . $plan->name,
            'prefill' => [
                'name' => $user->name,
                'email' => $user->email,
            ]
        ]);
    }

    /**
     * Process Stripe payment.
     */
    private function processStripe(Order $order, Plan $plan, string $currency, float $amount): \Illuminate\Http\JsonResponse
    {
        $gatewayConfig = PaymentGateway::where('provider', 'stripe')->first();

        if (!$gatewayConfig || !$gatewayConfig->is_active) {
            return response()->json(['success' => false, 'message' => 'Stripe is not active'], 400);
        }

        \Stripe\Stripe::setApiKey($gatewayConfig->secret);

        $checkoutSession = $this->createStripeCheckoutSession($order, $plan, $currency, $amount);

        $order->update(['gateway_transaction_id' => $checkoutSession->id]);

        return response()->json([
            'success' => true,
            'type' => 'redirect',
            'url' => $checkoutSession->url
        ]);
    }

    /**
     * Create Stripe checkout session.
     * 
     * @param Order $order The order being processed
     * @param Plan $plan The subscription plan
     * @param string $currency The payment currency (USD, INR, etc.)
     * @param float $amount The payment amount
     * @return object
     * @noinspection PhpInternalEntityUsedInspection
     */
    private function createStripeCheckoutSession(Order $order, Plan $plan, string $currency, float $amount): object
    {
        $sessionConfig = $this->buildStripeSessionConfig($order, $plan, $currency, $amount);

        // We use dynamic resolution to bypass IDE "too many types" limitation
        $sessionClass = '\Stripe\Checkout\Session';

        /** @var object $session */
        $session = $sessionClass::create($sessionConfig);

        return $session;
    }

    /**
     * Build Stripe checkout session configuration.
     * 
     * @return array<string, mixed> Configuration array for Stripe checkout session
     */
    private function buildStripeSessionConfig(Order $order, Plan $plan, string $currency, float $amount): array
    {
        $clientUrl = config('app.frontend_url') ?: config('app.url');

        return [
            'client_reference_id' => (string) $order->id,
            'payment_method_types' => ['card'],
            'line_items' => [
                [
                    'price_data' => [
                        'currency' => strtolower($currency),
                        'product_data' => ['name' => $plan->name . ' Plan'],
                        'unit_amount' => (int) ($amount * 100),
                    ],
                    'quantity' => 1,
                ]
            ],
            'mode' => 'payment',
            'metadata' => [
                'local_order_id' => (string) $order->id,
                'user_id' => (string) $order->user_id,
            ],
            'success_url' => route('api.checkout.verify.stripe') . '?session_id={CHECKOUT_SESSION_ID}&order_id=' . $order->id,
            'cancel_url' => $clientUrl . '/checkout/' . $plan->slug . '?cancel=true',
        ];
    }

    /**
     * Verify Stripe Payment (Redirect listener from Stripe)
     */
    public function verifyStripe(Request $request)
    {
        $validated = $request->validate([
            'session_id' => 'required|string',
            'order_id' => 'required|integer|exists:orders,id',
        ]);

        $session_id = (string) $validated['session_id'];
        $order = Order::whereKey($validated['order_id'])->where('gateway', 'stripe')->firstOrFail();
        $gatewayConfig = PaymentGateway::where('provider', 'stripe')->first();
        if (!$gatewayConfig || !$gatewayConfig->is_active) {
            return redirect(config('app.frontend_url') . '/dashboard?payment=failed');
        }
        \Stripe\Stripe::setApiKey($gatewayConfig->secret);

        try {
            $session = \Stripe\Checkout\Session::retrieve($session_id);
            if ($this->isValidStripeVerification($order, $session, $session_id)) {
                $order->update([
                    'gateway_response' => $session->toArray()
                ]);
                $this->fulfillOrder($order);
                return redirect(config('app.frontend_url') . '/dashboard?payment=success');
            }
        } catch (\Exception $e) {
            Log::error('Stripe Verification Error: ' . $e->getMessage());
        }

        return redirect(config('app.frontend_url') . '/dashboard?payment=failed');
    }

    /**
     * Verify Razorpay Payment (Called from frontend after successful payment)
     */
    public function verifyRazorpay(Request $request)
    {
        $request->validate([
            'razorpay_payment_id' => 'required',
            'razorpay_order_id' => 'required',
            'razorpay_signature' => 'required',
            'order_id' => 'required|exists:orders,id'
        ]);

        $order = Order::whereKey($request->order_id)
            ->where('gateway', 'razorpay')
            ->where('user_id', Auth::id())
            ->firstOrFail();
        $gatewayConfig = PaymentGateway::where('provider', 'razorpay')->first();
        $api = new \Razorpay\Api\Api($gatewayConfig->key, $gatewayConfig->secret);

        try {
            if ((string) $order->gateway_transaction_id !== (string) $request->razorpay_order_id) {
                return response()->json(['success' => false, 'message' => 'Order verification failed.'], 422);
            }

            $attributes = [
                'razorpay_order_id' => $request->razorpay_order_id,
                'razorpay_payment_id' => $request->razorpay_payment_id,
                'razorpay_signature' => $request->razorpay_signature
            ];

            $api->utility->verifyPaymentSignature($attributes);

            $order->update([
                'gateway_transaction_id' => $request->razorpay_payment_id,
                'gateway_response' => $attributes
            ]);

            $this->fulfillOrder($order);

            return response()->json(['success' => true]);

        } catch (\Exception $e) {
            $order->update(['status' => 'failed']);
            BillingPaymentFailed::dispatch($order, 'razorpay', $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    private function fulfillOrder(Order $order)
    {
        if ($order->status === 'paid')
            return;

        $order->update(['status' => 'paid']);
        $user = $order->user;

        $user->plan_id = $order->plan_id;
        $user->plan_purchased_at = now();
        $user->plan_expires_at = $order->plan->duration_in_days == 365 ? now()->addYear() : now()->addMonth();
        $user->save();

        // [License Integration] Automate license activation if this is a license plan
        if ($order->plan->is_license_plan) {
            try {
                $licenseService = app(\App\Services\System\LicenseVerificationService::class);
                // Determine license type based on plan slug or meta
                $licenseType = str_contains($order->plan->slug, 'extended') ? 'extended' : 'standard';
                
                $result = $licenseService->generateAndActivate($user->email, $licenseType);
                
                if ($result['success']) {
                    Log::info("License successfully auto-activated for user {$user->id} after purchase.");
                    // We can also store the key in session to show a popup on next page load
                    session()->flash('license_activated', true);
                    session()->flash('license_type', $licenseType);
                } else {
                    Log::error("Failed to auto-activate license for user {$user->id}: " . $result['message']);
                }
            } catch (\Exception $e) {
                Log::error("Error during license auto-activation: " . $e->getMessage());
            }
        }

        $invoice = $order->invoice()->create([
            'user_id' => $user->id,
            'invoice_number' => 'INV-' . strtoupper(uniqid()),
            'amount' => $order->amount,
            'status' => 'paid',
            'issued_at' => now(),
        ]);

        BillingOrderPaid::dispatch($order->fresh(), $invoice->fresh());

        try {
            Mail::to($user->email)->send(new OrderConfirmation($order));
        } catch (\Exception $e) {
            Log::error('Failed to send email: ' . $e->getMessage());
        }
    }

    /**
     * Process PayPal payment.
     */
    /**
     * Process PayPal payment.
     */
    private function processPaypal(Order $order, Plan $plan, string $currency, float $amount): \Illuminate\Http\JsonResponse
    {
        $gatewayConfig = PaymentGateway::where('provider', 'paypal')->first();

        if (!$gatewayConfig || !$gatewayConfig->is_active) {
            return response()->json(['success' => false, 'message' => 'PayPal is not active'], 400);
        }

        $paypalService = new \App\Services\PayPalService(
            $gatewayConfig->key,
            $gatewayConfig->secret,
            $gatewayConfig->mode
        );

        $returnUrl = route('api.checkout.verify.paypal') . '?order_id=' . $order->id;
        $cancelUrl = config('app.frontend_url') . '/checkout/' . $plan->slug . '?cancel=true';

        $result = $paypalService->createOrder($amount, $currency, $returnUrl, $cancelUrl, [
            'custom_id' => 'order:' . $order->id . ':user:' . $order->user_id,
            'invoice_id' => 'order-' . $order->id,
        ]);

        if (!$result['success']) {
            return response()->json(['success' => false, 'message' => $result['message']], 400);
        }

        $paypalOrder = $result['data'];
        $order->update(['gateway_transaction_id' => $paypalOrder['id']]);

        // Find approval link
        $approvalLink = null;
        foreach ($paypalOrder['links'] as $link) {
            if ($link['rel'] === 'approve') {
                $approvalLink = $link['href'];
                break;
            }
        }

        return response()->json([
            'success' => true,
            'type' => 'redirect',
            'url' => $approvalLink
        ]);
    }

    /**
     * Verify PayPal Payment
     */
    public function verifyPaypal(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|integer|exists:orders,id',
            'token' => 'required|string',
        ]);
        $order = Order::whereKey($validated['order_id'])->where('gateway', 'paypal')->firstOrFail();

        if ($order->status === 'paid') {
            return redirect(config('app.frontend_url') . '/dashboard?payment=success');
        }

        $gatewayConfig = PaymentGateway::where('provider', 'paypal')->first();
        $paypalService = new \App\Services\PayPalService(
            $gatewayConfig->key,
            $gatewayConfig->secret,
            $gatewayConfig->mode
        );

        $token = (string) $validated['token'];
        if ((string) $order->gateway_transaction_id !== $token) {
            Log::warning('PayPal verification rejected due to mismatched order token', [
                'order_id' => $order->id,
                'expected' => $order->gateway_transaction_id,
                'received' => $token,
            ]);
            return redirect(config('app.frontend_url') . '/dashboard?payment=failed');
        }

        $result = $paypalService->captureOrder($token);

        if ($result['success']) {
            $captureData = $result['data'];
            if ($this->isValidPaypalVerification($order, $captureData)) {
                $order->update([
                    'gateway_transaction_id' => $captureData['id'],
                    'gateway_response' => $captureData
                ]);
                $this->fulfillOrder($order);
                return redirect(config('app.frontend_url') . '/dashboard?payment=success');
            }
        }

        $reason = (string) data_get($result, 'message', 'PayPal capture failed');
        BillingPaymentFailed::dispatch($order, 'paypal', $reason);
        Log::error("PayPal Verification Failed for Order {$order->id}: " . json_encode($result));
        return redirect(config('app.frontend_url') . '/dashboard?payment=failed');
    }

    private function isValidStripeVerification(Order $order, object $session, string $sessionId): bool
    {
        if (($session->payment_status ?? null) !== 'paid') {
            return false;
        }

        if ((string) ($order->gateway_transaction_id ?? '') !== $sessionId) {
            return false;
        }

        if ((string) ($session->client_reference_id ?? '') !== (string) $order->id) {
            return false;
        }

        if ((string) data_get($session, 'metadata.local_order_id', '') !== (string) $order->id) {
            return false;
        }

        if ((string) data_get($session, 'metadata.user_id', '') !== (string) $order->user_id) {
            return false;
        }

        if ((int) ($session->amount_total ?? 0) !== (int) round(((float) $order->amount) * 100)) {
            return false;
        }

        return strtolower((string) ($session->currency ?? '')) === strtolower((string) $order->currency);
    }

    /**
     * @param  array<string,mixed>  $captureData
     */
    private function isValidPaypalVerification(Order $order, array $captureData): bool
    {
        if (($captureData['status'] ?? null) !== 'COMPLETED') {
            return false;
        }

        $purchaseUnit = $captureData['purchase_units'][0] ?? [];
        $capture = data_get($purchaseUnit, 'payments.captures.0', []);
        $amountValue = (string) data_get($capture, 'amount.value', '');
        $currencyCode = (string) data_get($capture, 'amount.currency_code', '');

        if ((string) ($purchaseUnit['custom_id'] ?? '') !== 'order:' . $order->id . ':user:' . $order->user_id) {
            return false;
        }

        if ((string) ($purchaseUnit['invoice_id'] ?? '') !== 'order-' . $order->id) {
            return false;
        }

        if ($amountValue !== number_format((float) $order->amount, 2, '.', '')) {
            return false;
        }

        return strtoupper($currencyCode) === strtoupper((string) $order->currency);
    }
}
