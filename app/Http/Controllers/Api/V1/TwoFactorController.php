<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;


class TwoFactorController extends Controller
{
    /**
     * Enable 2FA and get QR Code.
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        $google2fa = app('pragmarx.google2fa');

        // If secret doesn't exist, generate one
        if (!$user->two_factor_secret) {
            // Encrypt the secret
            $user->two_factor_secret = encrypt($google2fa->generateSecretKey());
            $user->save();
        }

        // Decrypt the secret for QR generation
        $secret = decrypt($user->two_factor_secret);

        // Generate QR Code SVG Inline
        $google2fa->setQrCodeBackend('svg');

        $qrCodeSvg = $google2fa->getQRCodeInline(
            config('app.name'),
            $user->email,
            $secret
        );


        return response()->json([
            'success' => true,
            'qr_code' => $qrCodeSvg,
            'secret' => $secret,
            'SETUP_KEY' => $secret
        ]);
    }

    /**
     * Confirm 2FA with OTP.
     */
    public function confirm(Request $request)
    {
        $request->validate([
            'code' => ['required', 'string'],
        ]);

        $user = Auth::user();
        $secret = decrypt($user->two_factor_secret);
        $google2fa = app('pragmarx.google2fa');

        $valid = $google2fa->verifyKey($secret, $request->code);

        if ($valid) {
            $user->two_factor_confirmed_at = now();
            // Generate recovery codes
            $recoveryCodes = [];
            for ($i = 0; $i < 8; $i++) {
                $recoveryCodes[] = \Illuminate\Support\Str::random(10) . '-' . \Illuminate\Support\Str::random(10);
            }
            $user->two_factor_recovery_codes = encrypt(json_encode($recoveryCodes));
            $user->save();

            return response()->json([
                'success' => true,
                'message' => 'Two-factor authentication verified and enabled.',
                'recovery_codes' => $recoveryCodes
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Invalid authentication code.'
        ], 422);
    }

    /**
     * Disable 2FA.
     */
    public function destroy(Request $request)
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = Auth::user();

        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Two-factor authentication disabled.'
        ]);
    }
}
