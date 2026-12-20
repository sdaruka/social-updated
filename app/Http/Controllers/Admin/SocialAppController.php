<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SocialApp;
use App\Services\Social\SocialAppSecretRotationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SocialAppController extends Controller
{
    public function __construct(
        private readonly SocialAppSecretRotationService $secretRotationService
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $apps = SocialApp::orderBy('name')->get();

        if ($request->wantsJson() || $request->is('api/*')) {
            return response()->json(['success' => true, 'data' => $apps]);
        }

        abort(404);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        abort(404);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'provider' => 'required|string|in:facebook,google,twitter,linkedin,instagram,youtube,tiktok',
            'client_id' => 'required|string|max:255',
            'client_secret' => 'required|string|min:8|max:255',
        ]);

        if ($request->wantsJson()) {
            $validated['is_active'] = $request->boolean('is_active');
        } else {
            $validated['is_active'] = $request->has('is_active');
        }

        $app = SocialApp::create($validated);

        if ($request->wantsJson() || $request->is('api/*')) {
            return response()->json(['success' => true, 'message' => 'App created successfully.', 'data' => $app]);
        }

        abort(404);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(SocialApp $socialApp)
    {
        if (request()->wantsJson() || request()->is('api/*')) {
            return response()->json(['success' => true, 'data' => $socialApp]);
        }
        abort(404);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, SocialApp $socialApp)
    {
        // \Log::info('Updating SocialApp', ['id' => $socialApp->id, 'data' => $request->all()]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'provider' => 'required|string|in:facebook,google,twitter,linkedin,instagram,youtube,tiktok',
            'client_id' => 'required|string|max:255',
            'client_secret' => 'nullable|string|min:8|max:255',
        ]);

        if ($request->wantsJson()) {
            $validated['is_active'] = $request->boolean('is_active');
        } else {
            $validated['is_active'] = $request->has('is_active');
        }

        if (array_key_exists('client_secret', $validated)) {
            $incomingSecret = is_string($validated['client_secret']) ? trim($validated['client_secret']) : null;
            if ($incomingSecret === '' || $incomingSecret === null) {
                unset($validated['client_secret']);
            } elseif ($incomingSecret === $socialApp->client_secret) {
                throw ValidationException::withMessages([
                    'client_secret' => 'New secret must be different from current secret.',
                ]);
            } else {
                $validated['client_secret'] = $incomingSecret;
            }
        }

        $socialApp = $this->secretRotationService->rotateIfNeeded($socialApp, $validated);
        \Log::info('SocialApp Updated', ['social_app_id' => $socialApp->id, 'new_data' => $socialApp->toArray()]);

        if ($request->wantsJson() || $request->is('api/*')) {
            return response()->json(['success' => true, 'message' => 'App updated successfully.', 'data' => $socialApp]);
        }

        abort(404);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(SocialApp $socialApp)
    {
        $socialApp->delete();

        if (request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'App deleted successfully.']);
        }

        return redirect()->route('admin.social-apps.index')->with('success', 'App deleted successfully.');
    }
    /**
     * Test connection to the social platform
     */
    public function testConnection(Request $request, $platform)
    {
        $this->authorize('manage_settings');

        $app = SocialApp::where('provider', $platform)->first();

        if (!$app) {
            return response()->json([
                'success' => false,
                'message' => "No configuration found for {$platform}. Please create the app first."
            ], 404);
        }

        if (empty($app->client_id) || empty($app->client_secret)) {
            return response()->json([
                'success' => false,
                'message' => "Client ID/Secret missing for {$platform}."
            ], 400);
        }

        // Real connectivity logic could go here (e.g. fetching App Access Token)
        // For now, we verify the config exists and looks valid.
        $status = true;
        $msg = "Connection configuration valid locally.";

        return response()->json([
            'success' => $status,
            'message' => $msg
        ]);
    }

    /**
     * Get required scopes for a platform
     */
    public function getScopes($platform)
    {
        $this->authorize('manage_settings');

        return response()->json(\App\Services\Social\SocialConfigService::getScopes($platform));
    }
}
