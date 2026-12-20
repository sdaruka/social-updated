<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class SettingsController extends Controller
{
    /**
     * Show the settings page.
     */
    public function index()
    {
        return view('settings.index');
    }

    /**
     * Update settings.
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'watermark_enabled' => 'nullable|string', // Checkbox sends 'on' or nothing
            'watermark_text' => 'nullable|string|max:255',
            'social_presets' => 'nullable|array',
            'social_presets.facebook.default_text' => 'nullable|string|max:1000',
            'social_presets.facebook.hashtags' => 'nullable|string|max:255',
            'social_presets.twitter.default_text' => 'nullable|string|max:280',
            'social_presets.twitter.hashtags' => 'nullable|string|max:255',
            'social_presets.linkedin.default_text' => 'nullable|string|max:1000',
            'social_presets.linkedin.hashtags' => 'nullable|string|max:255',
            'social_presets.instagram.default_text' => 'nullable|string|max:2200',
            'social_presets.instagram.hashtags' => 'nullable|string|max:255',
            'social_presets.youtube.default_title' => 'nullable|string|max:100',
            'social_presets.youtube.default_description' => 'nullable|string|max:5000',
            'social_presets.tiktok.default_caption' => 'nullable|string|max:2200',
            'social_presets.tiktok.hashtags' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        
        // Update Watermark Settings
        $user->watermark_enabled = $request->has('watermark_enabled');
        $user->watermark_text = $validated['watermark_text'];

        $settings = $user->settings ?? [];
        
        // Merge new presets with existing settings
        $settings['social_presets'] = $validated['social_presets'] ?? [];
        
        $user->settings = $settings;
        $user->save();

        return back()->with('success', 'Settings updated successfully.');
    }
}
