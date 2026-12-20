<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Jobs\LogVisitJob;
use Illuminate\Support\Str;

class TrackVisit
{
    /**
     * Paths to exclude from tracking.
     */
    private const EXCLUDED_PATHS = [
        'up',
        'health',
        'api/v1/admin/system-health',
        'api/v1/admin/analytics/*',
        'broadcasting/*',
        'sanctum/*',
        '_debugbar/*',
    ];

    /**
     * Bot keywords in user agents to skip.
     */
    private const BOT_KEYWORDS = [
        'bot', 'crawl', 'spider', 'slurp', 'wget', 'curl',
        'python', 'java/', 'httpclient', 'go-http-client',
        'headless', 'phantomjs', 'lighthouse', 'pagespeed',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!config('observability.analytics.enabled', true)) {
            return $response;
        }

        if ($this->shouldSkip($request)) {
            return $response;
        }

        $sessionId = $this->resolveSessionId($request, $response);

        LogVisitJob::dispatch([
            'user_id' => $request->user()?->id,
            'session_id' => $sessionId,
            'ip_address' => $request->ip(),
            'path' => Str::limit($request->path(), 500, ''),
            'method' => $request->method(),
            'referrer' => Str::limit($request->header('referer'), 500, ''),
            'user_agent' => Str::limit($request->userAgent(), 500, ''),
        ])->onQueue('default');

        return $response;
    }

    private function shouldSkip(Request $request): bool
    {
        // Skip non-GET/POST requests (OPTIONS, HEAD, etc.)
        if (!in_array($request->method(), ['GET', 'POST'], true)) {
            return true;
        }

        // Skip excluded paths
        $path = $request->path();
        foreach (self::EXCLUDED_PATHS as $excluded) {
            if (Str::is($excluded, $path)) {
                return true;
            }
        }

        // Check config-based exclusions
        $excludedPaths = (array) config('observability.analytics.excluded_paths', []);
        foreach ($excludedPaths as $excluded) {
            if (Str::is($excluded, $path)) {
                return true;
            }
        }

        // Skip excluded IPs
        $excludedIps = (array) config('observability.analytics.excluded_ips', []);
        if (in_array($request->ip(), $excludedIps, true)) {
            return true;
        }

        // Skip bots
        $ua = strtolower((string) $request->userAgent());
        foreach (self::BOT_KEYWORDS as $bot) {
            if (str_contains($ua, $bot)) {
                return true;
            }
        }

        // Skip static asset requests
        if (preg_match('/\.(css|js|png|jpg|jpeg|gif|ico|svg|woff2?|ttf|eot|map)$/i', $path)) {
            return true;
        }

        return false;
    }

    private function resolveSessionId(Request $request, Response $response): string
    {
        $cookieName = 'visitor_sid';
        $sessionId = $request->cookie($cookieName);

        if (!$sessionId) {
            $sessionId = Str::uuid()->toString();
            // Set cookie for 24 hours
            $cookie = cookie($cookieName, $sessionId, 1440, '/', null, $request->isSecure(), true, false, 'Lax');
            $response->headers->setCookie($cookie);
        }

        return $sessionId;
    }
}
