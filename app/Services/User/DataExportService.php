<?php

namespace App\Services\User;

use App\Models\User;
use ZipArchive;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DataExportService
{
    /**
     * Create a ZIP export for the given user.
     *
     * @return string|null Path to the generated ZIP file in storage
     */
    public function export(User $user): ?string
    {
        $exportId = Str::random(16);
        $fileName = "exports/user_{$user->id}_{$exportId}.zip";
        $tempDir = storage_path("app/temp/export_{$user->id}_{$exportId}");
        
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $zipPath = storage_path("app/{$fileName}");
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            Log::error("Failed to create ZIP for user {$user->id}");
            return null;
        }

        // 1. Export Profile Data
        $profileData = $user->only([
            'name', 'email', 'role', 'phone', 'company', 
            'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country',
            'created_at', 'updated_at'
        ]);
        $zip->addFromString('profile.json', json_encode($profileData, JSON_PRETTY_PRINT));

        // 2. Export Social Accounts
        $accounts = $user->socialAccounts()->get()->map(function ($account) {
            return [
                'provider' => $account->provider,
                'name' => $account->name,
                'provider_id' => $account->provider_account_id,
                'connected_at' => $account->created_at,
            ];
        })->toArray();
        $zip->addFromString('social_accounts.json', json_encode($accounts, JSON_PRETTY_PRINT));

        // 3. Export Posts
        $posts = $user->posts()->get()->map(function ($post) {
            return [
                'title' => $post->title,
                'content' => $post->content,
                'status' => $post->status,
                'scheduled_at' => $post->scheduled_at,
                'platforms' => $post->platforms,
                'created_at' => $post->created_at,
            ];
        })->toArray();
        $zip->addFromString('posts.json', json_encode($posts, JSON_PRETTY_PRINT));

        // 4. Export Orders & Invoices
        $orders = $user->hasMany(\App\Models\Order::class)->get()->map(function ($order) {
            return [
                'amount' => $order->amount,
                'currency' => $order->currency,
                'status' => $order->status,
                'gateway' => $order->gateway,
                'date' => $order->created_at,
            ];
        })->toArray();
        $zip->addFromString('billing_history.json', json_encode($orders, JSON_PRETTY_PRINT));

        // 5. Export Media Files
        $mediaItems = $user->media()->get();
        foreach ($mediaItems as $media) {
            if ($media->path && Storage::disk('public')->exists($media->path)) {
                $content = Storage::disk('public')->get($media->path);
                $zip->addFromString('media/' . $media->filename, $content);
            }
        }

        $zip->close();

        // Cleanup temp dir if any
        $this->deleteDirectory($tempDir);

        return $fileName;
    }

    private function deleteDirectory($dir): bool
    {
        if (!file_exists($dir)) {
            return true;
        }
        if (!is_dir($dir)) {
            return unlink($dir);
        }
        foreach (scandir($dir) as $item) {
            if ($item == '.' || $item == '..') {
                continue;
            }
            if (!$this->deleteDirectory($dir . DIRECTORY_SEPARATOR . $item)) {
                return false;
            }
        }
        return rmdir($dir);
    }
}
