<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CloseDbConnection
{
    public function handle($request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate($request, $response): void
    {
        DB::disconnect();
    }
}
