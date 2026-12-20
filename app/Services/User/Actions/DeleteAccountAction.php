<?php

namespace App\Services\User\Actions;

use App\Models\User;
use App\Models\SocialAccount;
use App\Models\Post;
use App\Models\Media;
use App\Models\AnalyticsSnapshot;
use App\Models\Order;
use App\Models\Invoice;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class DeleteAccountAction
{
    /**
     * Completely delete a user account and all associated data.
     */
    public function handle(User $user): bool
    {
        Log::warning("Initiating full account deletion for User ID: {$user->id} ({$user->email})");

        try {
            DB::beginTransaction();

            // 1. Disconnect and Delete Social Accounts
            $socialAccounts = $user->socialAccounts()->get();
            foreach ($socialAccounts as $account) {
                // Tokens are stored in the model, deleting the model removes them.
                $account->delete();
            }

            // 2. Delete Posts
            $user->posts()->delete();

            // 3. Delete Media and physical files
            $mediaItems = $user->media()->get();
            foreach ($mediaItems as $media) {
                if ($media->path) {
                    Storage::disk('public')->delete($media->path);
                }
                if ($media->thumbnail_path) {
                    Storage::disk('public')->delete($media->thumbnail_path);
                }
                if ($media->optimized_path) {
                    Storage::disk('public')->delete($media->optimized_path);
                }
                $media->delete();
            }

            // 4. Delete Analytics
            AnalyticsSnapshot::where('social_account_id', $user->socialAccounts()->pluck('id'))->delete();

            // 5. Delete Repurpose Jobs
            $user->repurposeJobs()->delete();

            // 6. Knowledge Base
            $user->knowledgeBases()->delete();

            // 7. Cleanup Orders/Invoices (Privacy choice: we keep them for accounting or delete?)
            // Usually, for GDPR, identity data must be wiped. Financial records might have legal retention.
            // We'll anonymize them and delete the associations.
            Order::where('user_id', $user->id)->update(['user_id' => null, 'gateway_response' => null]);
            Invoice::where('user_id', $user->id)->update(['user_id' => null]);

            // 8. Delete the User
            $user->delete();

            DB::commit();

            Log::info("Account deletion successful for User ID: {$user->id}");
            return true;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Account deletion failed for User ID: {$user->id}. Error: " . $e->getMessage());
            return false;
        }
    }
}
