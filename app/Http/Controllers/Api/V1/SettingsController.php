<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SettingsController extends Controller
{
    /**
     * Get user settings.
     */
    public function index()
    {
        $user = Auth::user();
        return response()->json([
            'success' => true,
            'watermark_enabled' => $user->watermark_enabled,
            'watermark_text' => $user->watermark_text,
            'settings' => $user->settings
        ]);
    }

    /**
     * Update user settings.
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'watermark_enabled' => 'nullable|boolean',
            'watermark_text' => 'nullable|string|max:255',
            'social_presets' => 'nullable|array',
            'social_presets.facebook.default_text' => 'nullable|string|max:1000',
            'social_presets.facebook.hashtags' => 'nullable|string|max:255',
            'social_presets.instagram.default_text' => 'nullable|string|max:2200',
            'social_presets.instagram.hashtags' => 'nullable|string|max:255',
            'social_presets.youtube.default_title' => 'nullable|string|max:100',
            'social_presets.youtube.default_description' => 'nullable|string|max:5000',
            'social_presets.tiktok.default_caption' => 'nullable|string|max:2200',
            'social_presets.tiktok.hashtags' => 'nullable|string|max:255',
        ]);

        $user = Auth::user();
        
        if ($request->has('watermark_enabled')) {
            $user->watermark_enabled = $request->boolean('watermark_enabled');
        }
        if ($request->has('watermark_text')) {
            $user->watermark_text = $validated['watermark_text'];
        }

        if ($request->has('social_presets')) {
            $settings = $user->settings ?? [];
            $settings['social_presets'] = $validated['social_presets'];
            $user->settings = $settings;
        }

        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Settings updated successfully.',
            'settings' => $user->settings
        ]);
    }
}
