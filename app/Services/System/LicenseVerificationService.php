<?php

namespace App\Services\System;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Exception;

class LicenseVerificationService
{
    private const ACTIVATE_ENDPOINT = 'https://license.bhumis.in/api/v1/licenses/activate';
    private const VERIFY_ENDPOINT = 'https://license.bhumis.in/api/v1/licenses/verify';
    private const LICENSE_FILE = 'system/license.json'; // Stored in storage/app/system/license.json

    /**
     * Generate a new license key from the server and activate it locally.
     * 
     * @param string $buyerEmail
     * @param string $licenseType 'standard' or 'extended'
     * @return array
     */
    public function generateAndActivate(string $buyerEmail, string $licenseType): array
    {
        try {
            $apiSecret = env('LICENSE_API_SECRET');
            
            if (!$apiSecret) {
                return ['success' => false, 'message' => 'LICENSE_API_SECRET is not configured.'];
            }

            // 1. Request new key from license server
            $baseUrl = rtrim(env('LICENSE_SERVER_URL', 'https://license.bhumis.in'), '/');
            $response = Http::withHeaders([
                'X-Api-Secret' => $apiSecret
            ])->timeout(15)->post("{$baseUrl}/api/v1/licenses/generate", [
                'buyer_email' => $buyerEmail,
                'license_type' => $licenseType
            ]);

            if (!$response->successful()) {
                Log::error('License generation failed', ['status' => $response->status(), 'body' => $response->body()]);
                return ['success' => false, 'message' => 'Failed to generate license key from server.'];
            }

            $data = $response->json();
            $purchaseCode = $data['purchase_code'] ?? null;

            if (!$purchaseCode) {
                return ['success' => false, 'message' => 'Server did not return a valid purchase code.'];
            }

            // 2. Activate the key for this domain
            return $this->activate($purchaseCode);

        } catch (Exception $e) {
            Log::error('License generateAndActivate failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
        }
    }

    /**
     * Activate the license by calling the remote server.
     * 
     * @param string $purchaseCode Environmental/CodeCanyon purchase code
     * @return array ['success' => bool, 'message' => string, 'type' => string|null]
     */
    public function activate(string $purchaseCode): array
    {
        try {
            $domain = request()->getHost();
            
            // Allow localhost for development? Usually Envato scripts block localhost or treat it specially.
            // We'll pass it to the server and let the server decide.

            $response = Http::timeout(10)->post(self::ACTIVATE_ENDPOINT, [
                'purchase_code' => $purchaseCode,
                'domain' => $domain,
                'product_id' => 'social_bhumis_saas' // You can customize this
            ]);

            if ($response->successful()) {
                $data = $response->json();
                
                if (isset($data['status']) && $data['status'] === 'active') {
                    // Valid license
                    $licenseType = $data['type'] ?? 'standard'; // standard or extended
                    $activationKey = $data['activation_key'] ?? uniqid('act_');

                    $this->saveLicense([
                        'purchase_code' => $purchaseCode,
                        'domain' => $domain,
                        'type' => $licenseType,
                        'activation_key' => $activationKey,
                        'last_verified_at' => now()->toDateTimeString(),
                    ]);

                    return [
                        'success' => true,
                        'message' => 'License activated successfully.',
                        'type' => $licenseType
                    ];
                }

                return [
                    'success' => false,
                    'message' => $data['message'] ?? 'Invalid license or domain.'
                ];
            }

            return [
                'success' => false,
                'message' => 'Failed to connect to the license server. Please try again later. (Error ' . $response->status() . ')'
            ];

        } catch (Exception $e) {
            Log::error('License activation failed: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'An unexpected error occurred during activation: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Re-verify the license silently in the background (used by cron).
     */
    public function verifySilently(): bool
    {
        $license = $this->getLicense();
        
        if (!$license || !isset($license['purchase_code'])) {
            return false;
        }

        try {
            $response = Http::timeout(10)->post(self::VERIFY_ENDPOINT, [
                'purchase_code' => $license['purchase_code'],
                'domain' => request()->getHost() ?? $license['domain'],
            ]);

            if ($response->successful()) {
                $data = $response->json();
                
                if (isset($data['status']) && $data['status'] === 'active') {
                    // Update verification timestamp
                    $license['last_verified_at'] = now()->toDateTimeString();
                    $license['type'] = $data['type'] ?? $license['type']; // sync type changes if any
                    $this->saveLicense($license);
                    return true;
                } else {
                    // License was revoked or domain changed!
                    Log::warning('License verification failed locally. Revoking license file.', ['response' => $data]);
                    $this->revokeLocalLicense();
                    return false;
                }
            }

            // If the server is just down, we don't revoke the license immediately.
            // We give it a grace period (e.g., 3 days).
            $lastVerified = \Carbon\Carbon::parse($license['last_verified_at']);
            if ($lastVerified->diffInDays(now()) > 3) {
                Log::error('License server unreachable for over 3 days. Revoking license.');
                $this->revokeLocalLicense();
                return false;
            }

            return true; 

        } catch (Exception $e) {
            Log::error('Silent license verification failed: ' . $e->getMessage());
            return true; // Assume valid if server is down (within grace period)
        }
    }

    /**
     * Check if the system currently has a valid license file.
     */
    public function fallsbackIsValid(): bool
    {
        $license = $this->getLicense();
        return $license && isset($license['activation_key']);
    }

    /**
     * Check if the 14-day trial is currently active.
     */
    public function isTrialActive(): bool
    {
        $trialExpiresAt = env('TRIAL_EXPIRES_AT');
        if (!$trialExpiresAt) {
            return false;
        }

        $localValid = now()->lessThan(\Carbon\Carbon::parse($trialExpiresAt));
        
        // If locally expired, definitely false
        if (!$localValid) {
            return false;
        }

        // Phone Home Verification (Optional: Cache for 1 hour to avoid excessive hits)
        $cacheKey = 'trial_server_check_' . request()->getHost();
        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 3600, function () use ($localValid) {
            try {
                $serverUrl = env('LICENSE_SERVER_URL', 'https://license.bhumis.in');
                $response = Http::timeout(5)->get($serverUrl . '/api/v1/licenses/trial/verify', [
                    'domain' => request()->getHost()
                ]);

                if ($response->successful()) {
                    $serverData = $response->json();
                    return (bool) ($serverData['is_valid'] ?? false);
                }
            } catch (Exception $e) {
                // If server is down, fallback to local check but log it
                Log::error('Trial server check failed: ' . $e->getMessage());
            }

            return $localValid;
        });
    }

    /**
     * Get the number of days remaining in the trial.
     */
    public function getTrialDaysLeft(): int
    {
        $expiry = env('TRIAL_EXPIRES_AT');
        
        if (!$expiry) {
            return 0;
        }

        try {
            $expiryDate = \Carbon\Carbon::parse($expiry);
            $days = now()->diffInDays($expiryDate, false);
            return $days > 0 ? (int)$days : 0;
        } catch (Exception $e) {
            return 0;
        }
    }

    /**
     * Get the current license type.
     */
    public function getLicenseType(): string
    {
        $license = $this->getLicense();
        return $license['type'] ?? 'standard'; // default to standard
    }

    /**
     * Check if the license is Extended.
     */
    public function isExtended(): bool
    {
        return strtolower($this->getLicenseType()) === 'extended';
    }

    /**
     * Save the license array to secure storage.
     */
    protected function saveLicense(array $data): void
    {
        // Save to local storage (app/storage) which is not publicly accessible
        Storage::disk('local')->put(self::LICENSE_FILE, json_encode($data, JSON_PRETTY_PRINT));
    }

    /**
     * Get the license array from secure storage.
     */
    protected function getLicense(): ?array
    {
        if (Storage::disk('local')->exists(self::LICENSE_FILE)) {
            $content = Storage::disk('local')->get(self::LICENSE_FILE);
            return json_decode($content, true);
        }
        return null;
    }

    /**
     * Destroy the local license file (deactivation).
     */
    protected function revokeLocalLicense(): void
    {
        if (Storage::disk('local')->exists(self::LICENSE_FILE)) {
            Storage::disk('local')->delete(self::LICENSE_FILE);
        }
    }
}
