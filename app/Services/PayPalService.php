<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PayPalService
{
    protected $baseUrl;
    protected $clientId;
    protected $clientSecret;

    public function __construct($clientId, $clientSecret, $mode = 'sandbox')
    {
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;

        if ($mode === 'live') {
            $this->baseUrl = 'https://api-m.paypal.com';
        } else {
            $this->baseUrl = 'https://api-m.sandbox.paypal.com';
        }
    }

    private function getAccessToken()
    {
        $response = Http::withBasicAuth($this->clientId, $this->clientSecret)
            ->asForm()
            ->post("{$this->baseUrl}/v1/oauth2/token", [
                'grant_type' => 'client_credentials',
            ]);

        if ($response->successful()) {
            return $response->json()['access_token'];
        }

        Log::error('PayPal Access Token Failed: ' . $response->body());
        return null;
    }

    public function createOrder($amount, $currency, $returnUrl, $cancelUrl, array $purchaseUnit = [])
    {
        $token = $this->getAccessToken();
        if (!$token)
            return ['success' => false, 'message' => 'Auth failed'];

        $payload = [
            'intent' => 'CAPTURE',
            'purchase_units' => [
                array_merge([
                    'amount' => [
                        'currency_code' => $currency,
                        'value' => number_format($amount, 2, '.', '')
                    ]
                ], $purchaseUnit)
            ],
            'application_context' => [
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
                'user_action' => 'PAY_NOW'
            ]
        ];

        $response = Http::withToken($token)
            ->post("{$this->baseUrl}/v2/checkout/orders", $payload);

        if ($response->successful()) {
            return ['success' => true, 'data' => $response->json()];
        }

        Log::error('PayPal Create Order Failed: ' . $response->body());
        return ['success' => false, 'message' => $response->json()['message'] ?? 'Order creation failed'];
    }

    public function captureOrder($orderId)
    {
        $token = $this->getAccessToken();
        if (!$token)
            return ['success' => false, 'message' => 'Auth failed'];

        $response = Http::withToken($token)
            ->post("{$this->baseUrl}/v2/checkout/orders/{$orderId}/capture", [
                'headers' => ['Content-Type' => 'application/json']
            ]);

        if ($response->successful()) {
            return ['success' => true, 'data' => $response->json()];
        }

        Log::error('PayPal Capture Failed: ' . $response->body());
        return ['success' => false, 'message' => $response->json()['message'] ?? 'Capture failed'];
    }
}
