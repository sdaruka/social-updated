<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPlanLimits
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  $feature
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();
        
        if (!$user) {
            return $next($request);
        }

        if (!$user->canUseFeature($feature)) {
            \Illuminate\Support\Facades\Log::info("Plan limit reached for User ID: {$user->id}", [
                'role' => $user->role,
                'feature' => $feature,
                'plan' => $user->plan ? $user->plan->name : 'No Plan',
                'limits' => $user->plan ? $user->plan->limits : [],
                'usage' => $user->getFeatureUsage($feature)
            ]);

            return response()->json([
                'success' => false,
                'message' => "Your plan limit for " . str_replace('_', ' ', $feature) . " has been reached.",
                'error' => [
                    'code' => 'PLAN_LIMIT_EXCEEDED',
                    'upgrade_url' => '/plans',
                    'debug' => [
                        'user_id' => $user->id,
                        'role' => $user->role,
                        'feature' => $feature,
                        'limit' => $user->getFeatureLimit($feature),
                        'usage' => $user->getFeatureUsage($feature)
                    ]
                ]
            ], 402); // 402 Payment Required prevents standard 403 Forbidden interceptor interception
        }
        
        return $next($request);
    }
}
