<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    use \App\Traits\SanitizesUtf8;

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'device_name' => 'required',
            'two_factor_code' => 'nullable|string',
            'recovery_code' => 'nullable|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $this->validateTwoFactorChallenge($user, $request);

        return $this->safeJson([
            'success' => true,
            'token' => $user->createToken($request->device_name)->plainTextToken,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'social_accounts' => $user->socialAccounts,
                'permissions' => $user->permissions()->pluck('name'),
                'two_factor_confirmed_at' => $user->two_factor_confirmed_at,
                'license_type' => app(\App\Services\System\LicenseVerificationService::class)->getLicenseType(),
            ]
        ]);
    }

    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'user',
        ]);

        return $this->safeJson([
            'success' => true,
            'token' => $user->createToken('web')->plainTextToken,
            'user' => $user
        ], 201);
    }

    public function logout(Request $request)
    {
        // Delete current token (only if it's a real database token, not a session-based TransientToken)
        $user = $request->user();
        if ($user) {
            $token = $user->currentAccessToken();
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }
        }

        // Also clear the web guard session if exists (essential for SPA stateful auth)
        Auth::guard('web')->logout();

        // Invalidate and regenerate token for session security
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully'
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return $this->safeJson([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'avatar' => $user->avatar,
                'plan_id' => $user->plan_id,
                'plan_expires_at' => $user->plan_expires_at,
                'social_accounts' => $user->socialAccounts,
                'permissions' => $user->permissions()->pluck('name'),
                'two_factor_confirmed_at' => $user->two_factor_confirmed_at,
                'license_type' => app(\App\Services\System\LicenseVerificationService::class)->getLicenseType(),
                'is_trial' => app(\App\Services\System\LicenseVerificationService::class)->isTrialActive(),
                'trial_days_left' => app(\App\Services\System\LicenseVerificationService::class)->getTrialDaysLeft(),
                'license_activated' => session('license_activated', false),
                'license_activated_type' => session('license_type'),
            ]
        ]);
    }

    public function impersonate(Request $request, User $user)
    {
        // Check if current user is admin
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Unauthorized actions.'], 403);
        }

        // Cannot impersonate yourself if you are already logged in as yourself
        if ($request->user()->id === $user->id) {
            return response()->json(['message' => 'You cannot impersonate yourself.'], 400);
        }

        return $this->safeJson([
            'success' => true,
            'token' => $user->createToken('admin-impersonation')->plainTextToken,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'social_accounts' => $user->socialAccounts,
                'license_type' => app(\App\Services\System\LicenseVerificationService::class)->getLicenseType(),
                'is_trial' => app(\App\Services\System\LicenseVerificationService::class)->isTrialActive(),
                'trial_days_left' => app(\App\Services\System\LicenseVerificationService::class)->getTrialDaysLeft(),
            ],
            'message' => "Impersonating {$user->name}"
        ]);
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The provided password does not match your current password.'],
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($request->password),
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.'
        ]);
    }

    public function logoutOthers(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $currentToken = $user->currentAccessToken();

        // If it's a real personal access token, we can filter by ID
        if ($currentToken && property_exists($currentToken, 'id')) {
            $user->tokens()
                ->where('id', '!=', $currentToken->id)
                ->delete();
        } else {
            // If it's a TransientToken (session-based), just delete all tokens 
            // since none of them represent the current session.
            $user->tokens()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out of all other devices.'
        ]);
    }

    private function safeJson(array $payload, int $status = 200)
    {
        $sanitized = $this->sanitizeDataUtf8($payload);

        try {
            return response()->json(
                $sanitized,
                $status,
                [],
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            );
        } catch (\Throwable $e) {
            Log::error('Auth JSON encoding failed after sanitization', [
                'error' => $e->getMessage(),
                'user_id' => $payload['user']['id'] ?? null,
            ]);

            return response()->json([
                'success' => (bool) ($payload['success'] ?? false),
                'token' => $payload['token'] ?? null,
                'user' => [
                    'id' => $payload['user']['id'] ?? null,
                    'email' => $payload['user']['email'] ?? null,
                    'role' => $payload['user']['role'] ?? null,
                ],
                'message' => 'Response sanitized due to encoding issue',
            ], $status, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }

    private function validateTwoFactorChallenge(User $user, Request $request): void
    {
        if (!$user->two_factor_confirmed_at) {
            return;
        }

        $twoFactorCode = trim((string) $request->input('two_factor_code', ''));
        $recoveryCode = trim((string) $request->input('recovery_code', ''));

        if ($twoFactorCode === '' && $recoveryCode === '') {
            throw ValidationException::withMessages([
                'two_factor_code' => ['Two-factor authentication code is required.'],
            ]);
        }

        if ($recoveryCode !== '' && $this->consumeRecoveryCode($user, $recoveryCode)) {
            return;
        }

        if ($twoFactorCode === '' || !$user->two_factor_secret) {
            throw ValidationException::withMessages([
                'two_factor_code' => ['Invalid two-factor authentication code.'],
            ]);
        }

        $secret = decrypt($user->two_factor_secret);
        $google2fa = app('pragmarx.google2fa');

        if (!$google2fa->verifyKey($secret, $twoFactorCode)) {
            throw ValidationException::withMessages([
                'two_factor_code' => ['Invalid two-factor authentication code.'],
            ]);
        }
    }

    private function consumeRecoveryCode(User $user, string $recoveryCode): bool
    {
        if (!$user->two_factor_recovery_codes) {
            return false;
        }

        $storedCodes = json_decode(decrypt($user->two_factor_recovery_codes), true);
        if (!is_array($storedCodes)) {
            return false;
        }

        $index = array_search($recoveryCode, $storedCodes, true);
        if ($index === false) {
            return false;
        }

        unset($storedCodes[$index]);
        $user->two_factor_recovery_codes = encrypt(json_encode(array_values($storedCodes)));
        $user->save();

        return true;
    }
}
