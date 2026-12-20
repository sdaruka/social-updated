<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SanitizeInput
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->all();
        
        array_walk_recursive($input, function (&$value) {
            if (is_string($value)) {
                // Strip HTML tags except safe ones
                $value = $this->sanitize($value);
            }
        });

        $request->merge($input);

        return $next($request);
    }

    /**
     * Sanitize string input
     */
    protected function sanitize(string $value): string
    {
        // Trim whitespace
        $value = trim($value);
        
        // Remove null bytes
        $value = str_replace(chr(0), '', $value);
        
        // Strip all HTML tags for maximum security
        // If you need to allow specific tags, use:
        // $value = strip_tags($value, '<p><br><strong><em><u>');
        $value = strip_tags($value);
        
        // Remove any remaining script attempts
        $value = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $value);
        $value = preg_replace('/javascript:/i', '', $value);
        $value = preg_replace('/on\w+\s*=/i',  '', $value); // Remove event handlers
        
        return $value;
    }
}
