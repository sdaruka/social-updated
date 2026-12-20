<?php

namespace App\Http\Middleware;

use App\Support\Observability\ObservabilityContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class InjectTraceContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $traceId = $request->header('X-Trace-Id');
        if (!is_string($traceId) || trim($traceId) === '') {
            $traceId = (string) Str::uuid();
        }

        $request->attributes->set('trace_id', $traceId);
        ObservabilityContext::bind($traceId, [
            'method' => $request->method(),
            'path' => $request->path(),
        ]);

        $response = $next($request);
        $response->headers->set('X-Trace-Id', $traceId);

        return $response;
    }
}
