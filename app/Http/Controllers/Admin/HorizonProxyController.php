<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class HorizonProxyController extends Controller
{
    public function index()
    {
        // Check if user is admin
        if (!auth()->check() || !in_array(auth()->user()->role, ['admin', 'super admin'])) {
            abort(403, 'Unauthorized access to Queue Monitor');
        }

        // Redirect to Horizon with authentication
        return redirect('/horizon');
    }

    public function connect(Request $request)
    {
        if (!$request->hasValidSignature()) {
            \Log::warning('Horizon SSO rejected: invalid signature', [
                'url' => $request->fullUrl(),
                'ip' => $request->ip(),
            ]);
            abort(401);
        }

        // Log the user in
        $userId = $request->query('user_id');

        if (!$userId) {
            \Log::warning('Horizon SSO rejected: missing user_id', [
                'url' => $request->fullUrl(),
                'ip' => $request->ip(),
            ]);
            abort(400, 'User ID missing');
        }

        // Find user and check if they are admin
        $user = \App\Models\User::find($userId);

        if (!$user || !in_array($user->role, ['admin', 'super admin'])) {
            \Log::warning('Horizon SSO rejected: user unauthorized', [
                'user_id' => $userId,
                'ip' => $request->ip(),
            ]);
            abort(403, 'Unauthorized');
        }

        // Persist authenticated web session before redirecting to Horizon SPA.
        // Prevent regenerating the session if the user is already authenticated in this session context, 
        // which would invalidate the parent SPA's session cookie and cause an iframe dropout.
        if (auth('web')->id() !== $user->id) {
            /** @var \Illuminate\Contracts\Auth\StatefulGuard $guard */
            $guard = auth('web');
            $guard->login($user, true);

            $request->session()->regenerate();
            $request->session()->save();
        }

        // \Log::info('Horizon SSO success', [
        //     'user_id' => $user->id,
        //     'session_id' => $request->session()->getId(),
        //     'ip' => $request->ip(),
        // ]);

        return redirect('/horizon');
    }
}
