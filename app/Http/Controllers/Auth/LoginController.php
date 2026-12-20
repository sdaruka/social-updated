<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Models\SocialAccount;
use Laravel\Socialite\Facades\Socialite;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials)) {
            $request->session()->regenerate();

            return $this->authenticated($request, Auth::user())
                ?: redirect()->intended('/');
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    protected function authenticated(Request $request, $user)
    {
        if ($user->role === 'admin' || $user->role === 'super admin') {
            return redirect()->route('admin.dashboard');
        }

        return redirect()->route('dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function redirectToProvider($provider)
    {
        $scopes = \App\Services\Social\SocialConfigService::getScopes($provider, 'login');
        
        $driver = Socialite::driver($provider)->scopes($scopes);

        if ($provider === 'google') {
            $driver->with(['access_type' => 'offline', 'prompt' => 'consent']);
        }

        return $driver->redirect();
    }

    /**
     * Obtain the user information from the Provider.
     */
    public function handleProviderCallback($provider)
    {
        \Log::info("Handling callback for provider: $provider");
        try {
            // Hand off to SocialAccountController if this is a "Connect" request rather than a login request
            if (Auth::check() && session('social_connect_intent')) {
                return app(\App\Http\Controllers\SocialAccountController::class)->handleProviderCallback($provider);
            }

            $socialUser = Socialite::driver($provider)->stateless()->user();
            \Log::info("Social User retrieved: " . $socialUser->getEmail());

            // 1. Find User OR Create a new one
            $user = User::firstOrCreate(
                ['email' => $socialUser->getEmail()],
                [
                    'name' => $socialUser->getName(),
                    'email_verified_at' => now(),
                    'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(16)), // Random password
                ]
            );
            \Log::info("User found/created: " . $user->id);

            // 2. Link Social Account (Save Tokens)
            $accountData = [
                'provider_account_id' => $socialUser->getId(),
                'name' => $socialUser->getName(),
                'avatar' => $socialUser->getAvatar(),
                'token' => $socialUser->token,
                'token_expires_at' => isset($socialUser->expiresIn) 
                    ? now()->addSeconds($socialUser->expiresIn) 
                    : null,
            ];

            // Only update refresh token if Google sends a new one
            if ($socialUser->refreshToken) {
                $accountData['refresh_token'] = $socialUser->refreshToken;
            }

            SocialAccount::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'provider' => $provider
                ],
                $accountData
            );
            \Log::info("Social Account linked.");

            // 3. Generate Sanctum token for API authentication (per architecture)
            $token = $user->createToken($provider . '-login')->plainTextToken;
            \Log::info("Sanctum token created for user");

            // 4. Redirect to SPA with token
            // The SPA will capture the token from URL hash and save it to localStorage
            $redirectUrl = ($user->role === 'admin' || $user->role === 'super admin') ? '/admin' : '/dashboard';
            
            return redirect($redirectUrl . '#token=' . urlencode($token) . '&user=' . urlencode(json_encode([
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'avatar' => $user->avatar,
            ])));

        } catch (\Exception $e) {
            \Log::error("Social Login Error: " . $e->getMessage());
            \Log::error($e->getTraceAsString());
            return redirect('/login')->with('error', 'Login failed: ' . $e->getMessage());
        }
    }
}
