<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;

class PaymentGatewayController extends Controller
{
    public function index()
    {
        $this->authorize('view_settings');

        $providers = ['razorpay', 'phonepe', 'paytm', 'stripe', 'payu', 'paypal'];
        $gateways = [];

        foreach ($providers as $provider) {
            $gateways[$provider] = PaymentGateway::firstOrCreate([
                'provider' => $provider
            ]);
        }

        return response()->json([
            'gateways' => $gateways
        ]);
    }

    public function update(Request $request)
    {
        $this->authorize('edit_settings');

        $validated = $request->validate([
            'gateways' => 'required|array',
            'gateways.*.provider' => 'required|string|in:razorpay,phonepe,paytm,stripe,payu,paypal',
            'gateways.*.key' => 'nullable|string',
            'gateways.*.secret' => 'nullable|string',
            'gateways.*.mode' => 'required|string|in:sandbox,live',
        ]);

        foreach ($request->gateways as $provider => $data) {
            $gateway = PaymentGateway::where('provider', $provider)->first();
            if ($gateway) {
                // Determine if active was checked
                // In JSON, it's boolean true/false usually, but let's handle boolean or presence
                $isActive = filter_var($data['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN);

                $updateData = [
                    'mode' => $data['mode'],
                    'is_active' => $isActive,
                ];

                if (!empty($data['key'])) {
                    $updateData['key'] = $data['key'];
                }

                if (!empty($data['secret']) && $data['secret'] !== '********') {
                    $updateData['secret'] = $data['secret'];
                }

                $gateway->update($updateData);
            }
        }

        return response()->json(['success' => true, 'message' => 'Settings updated successfully']);
    }
}
