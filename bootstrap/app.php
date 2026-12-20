<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\SetUserTimezone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        channels: __DIR__ . '/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->api(prepend: [
            \App\Http\Middleware\ResolveTenantContext::class,
            \App\Http\Middleware\InjectTraceContext::class,
        ]);
        $middleware->api(append: [
            \App\Http\Middleware\VerifyLicense::class,
            \App\Http\Middleware\RateLimitApi::class,
            \App\Http\Middleware\CloseDbConnection::class,
            \App\Http\Middleware\NormalizeApiErrorEnvelope::class,
            \App\Http\Middleware\TrackVisit::class,
        ]);

        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'plan_limit' => \App\Http\Middleware\CheckPlanLimits::class,
            'license.valid' => \App\Http\Middleware\VerifyLicense::class,
            'license.extended' => \App\Http\Middleware\RequireExtendedLicense::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\VerifyLicense::class,
            // SetUserTimezone::class, // DISABLED: Was causing timestamp inconsistencies
            \App\Http\Middleware\CloseDbConnection::class,
        ]);

        // Trust all proxies (Cloudflare/Hostinger Load Balancers)
        $middleware->trustProxies(at: '*');

        $middleware->redirectTo(
            guests: fn(\Illuminate\Http\Request $request) => $request->is('api/*') ? null : '/login',
            users: '/dashboard'
        );
        $middleware->statefulApi(); // Added for Sanctum SPA support
        $middleware->validateCsrfTokens(except: [
            '/home/central_webhook_callback', // Allow FB Webhook
            '/webhook/facebook' // Legacy just in case
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $e, \Illuminate\Http\Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => 'Unauthenticated.',
                'error_code' => 'UNAUTHORIZED',
                'retryable' => false,
            ], 401);
        });

        $exceptions->render(function (AuthorizationException $e, \Illuminate\Http\Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => $e->getMessage() !== '' ? $e->getMessage() : 'Forbidden.',
                'error_code' => 'FORBIDDEN',
                'retryable' => false,
            ], 403);
        });

        $exceptions->render(function (ValidationException $e, \Illuminate\Http\Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            $errors = $e->errors();
            return response()->json([
                'success' => false,
                'error' => 'Validation failed.',
                'error_code' => 'VALIDATION_ERROR',
                'retryable' => false,
                'details' => $errors,
                'errors' => $errors,
            ], 422);
        });

        $exceptions->render(function (ModelNotFoundException $e, \Illuminate\Http\Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => 'Resource not found.',
                'error_code' => 'NOT_FOUND',
                'retryable' => false,
            ], 404);
        });

        $exceptions->render(function (HttpExceptionInterface $e, \Illuminate\Http\Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => $e->getMessage() !== '' ? $e->getMessage() : 'Request failed.',
                'error_code' => 'HTTP_' . $e->getStatusCode(),
                'retryable' => $e->getStatusCode() >= 500,
            ], $e->getStatusCode());
        });

        \Sentry\Laravel\Integration::handles($exceptions);
    })->create();
