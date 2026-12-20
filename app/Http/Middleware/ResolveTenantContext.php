<?php

namespace App\Http\Middleware;

use App\Support\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = TenantResolver::resolveTenantId($request);

        if ($tenantId !== null) {
            $request->attributes->set('tenant_id', $tenantId);
            app()->instance('tenant_id', $tenantId);
            Log::withContext(['tenant_id' => $tenantId]);
        }

        return $next($request);
    }
}
