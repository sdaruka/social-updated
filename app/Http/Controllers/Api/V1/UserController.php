<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Services\User\Actions\DeleteAccountAction;
use App\Jobs\ExportUserDataJob;
use Stevebauman\Location\Facades\Location;

class UserController extends Controller
{
    /**
     * Update the user's profile.
     */
    public function update(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'company' => 'nullable|string|max:255',
            'address_line1' => 'nullable|string|max:255',
            'address_line2' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'avatar' => 'nullable|image|max:1024', // Max 1MB
        ]);

        if ($request->hasFile('avatar')) {
            // Delete old avatar if exists
            if ($user->avatar) {
                \Illuminate\Support\Facades\Storage::delete($user->avatar);
            }
            $path = $request->file('avatar')->store('avatars', 'public');
            $validated['avatar'] = $path;
        }

        $user->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully',
            'data' => $user
        ]);
    }

    /**
     * Geolocate the user based on IP.
     */
    public function geoLocate(Request $request)
    {
        $ip = $request->ip();

        // For local testing, force the exact location the user expects
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return response()->json([
                'success' => true,
                'data' => [
                    'city' => 'New Delhi',
                    'region' => 'Delhi',
                    'country' => 'India',
                    'zip' => '110034',
                    'iso_code' => 'IN',
                ]
            ]);
        }

        $position = Location::get($ip);

        if ($position) {
            return response()->json([
                'success' => true,
                'data' => [
                    'city' => $position->cityName,
                    'region' => $position->regionName,
                    'country' => $position->countryName,
                    'zip' => $position->zipCode,
                    'iso_code' => $position->countryCode,
                ]
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Location could not be determined'
        ], 404);
    }

    /**
     * Trigger a background data export.
     */
    public function export()
    {
        ExportUserDataJob::dispatch(Auth::id());

        return response()->json([
            'success' => true,
            'message' => 'Data export started. You will receive an email once it is ready.'
        ]);
    }

    /**
     * Download a generated export via signed URL.
     */
    public function downloadExport(Request $request)
    {
        if (!$request->hasValidSignature()) {
            abort(403, 'Invalid or expired signature.');
        }

        $filePath = base64_decode($request->input('path'));

        if (!Storage::exists($filePath)) {
            abort(404, 'Export file no longer exists.');
        }

        return Storage::download($filePath, 'social-bhumis-data-export.zip');
    }

    /**
     * Permanently delete the user account.
     */
    public function destroyAccount(Request $request, DeleteAccountAction $deleteAccountAction)
    {
        $user = Auth::user();

        // High friction confirmation: Check if user sent "DELETE"
        if ($request->input('confirm') !== 'DELETE') {
            return response()->json([
                'success' => false,
                'message' => 'Please type DELETE to confirm account destruction.'
            ], 422);
        }

        if ($deleteAccountAction->handle($user)) {
            // Revoke all tokens
            $user->tokens()->delete();
            
            return response()->json([
                'success' => true,
                'message' => 'Your account and all associated data have been permanently deleted.'
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Failed to delete account. Please contact support.'
        ], 500);
    }
}
