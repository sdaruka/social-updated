<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Log;

class HorizonController extends Controller
{
    /**
     * Generate a signed URL for Horizon SSO.
     */
    public function auth(Request $request)
    {
        // Ensure user is authenticated via API
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        if (!in_array($user->role, ['admin', 'super admin'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Generate signed URL to the Web SSO route
        // Valid for 5 minutes to avoid expiration during dashboard load/reload.
        $url = URL::temporarySignedRoute('horizon.sso', now()->addMinutes(5), [
            'user_id' => $user->id,
            'ts' => time()
        ]);

        if ($request->isSecure() || str_starts_with((string) config('app.url'), 'https://')) {
            $url = preg_replace('/^http:\/\//i', 'https://', $url);
        }

        Log::info('Horizon auth URL issued', [
            'user_id' => $user->id,
            'secure_request' => $request->isSecure(),
        ]);

        return response()->json([
            'url' => $url
        ]);
    }
}
