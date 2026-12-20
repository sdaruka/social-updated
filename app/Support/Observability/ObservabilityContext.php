<?php

namespace App\Support\Observability;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Support\TenantResolver;

class ObservabilityContext
{
    public static function resolveTraceId(?Request $request = null): string
    {
        if (app()->bound('trace_id')) {
            $bound = app('trace_id');
            if (is_string($bound) && $bound !== '') {
                return $bound;
            }
        }

        $request = $request ?: (app()->bound('request') ? request() : null);
        $traceId = $request?->attributes->get('trace_id') ?: $request?->header('X-Trace-Id');

        if (!is_string($traceId) || trim($traceId) === '') {
            $traceId = (string) Str::uuid();
        }

        return $traceId;
    }

    public static function bind(string $traceId, array $context = []): void
    {
        app()->instance('trace_id', $traceId);
        Log::withContext(self::context($context, $traceId));
    }

    public static function context(array $context = [], ?string $traceId = null): array
    {
        $tenantId = null;
        if (app()->bound('tenant_id')) {
            $tenantId = app('tenant_id');
        } elseif (app()->bound('request')) {
            $tenantId = TenantResolver::resolveTenantId(request());
        }

        $merged = array_merge(
            [
                'trace_id' => $traceId ?: self::resolveTraceId(),
                'user_id' => Auth::id(),
                'tenant_id' => $tenantId,
            ],
            $context
        );

        return array_filter($merged, static fn($value) => $value !== null && $value !== '');
    }
}
