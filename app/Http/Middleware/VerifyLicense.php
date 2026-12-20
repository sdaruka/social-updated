<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\System\LicenseVerificationService;

class VerifyLicense
{
    /**
     * @var LicenseVerificationService
     */
    protected $licenseService;

    public function __construct(LicenseVerificationService $licenseService)
    {
        $this->licenseService = $licenseService;
    }

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Bypass completely in testing environment
        if (app()->environment('testing')) {
            return $next($request);
        }

        // Bypass installation, trial-expired, and activation routes
        // Also allow access to billing/plans routes during trial-expired so they can pay.
        if ($request->is('clear-cache-temp*') || $request->is('install*') || $request->is('trial-expired*') || $request->is('activate-license*') || $request->is('api/v1/install*') || $request->is('account*') || $request->is('api/v1/plans*') || $request->is('api/v1/checkout*')) {
            return $next($request);
        }

        if (!$this->licenseService->fallsbackIsValid()) {
            // Check if trial is active
            if ($this->licenseService->isTrialActive()) {
                return $next($request);
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Your 14-day trial has expired or the system is not activated. Please purchase a license to continue.',
                    'trial_expired' => true
                ], 403);
            }

            // If trial was started but expired, go to trial-expired page
            if (env('TRIAL_EXPIRES_AT')) {
                return redirect()->route('trial.expired');
            }

            // Otherwise redirect to installation/activation wizard
            return redirect('/install');
        }

        return $next($request);
    }
}
