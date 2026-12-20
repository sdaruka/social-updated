<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\System\LicenseVerificationService;

class RequireExtendedLicense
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

        if (!$this->licenseService->isExtended()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'This premium feature requires an Extended License. Please upgrade your license to access it.'
                ], 403);
            }
            abort(403, 'This premium feature requires an Extended License.');
        }

        return $next($request);
    }
}
