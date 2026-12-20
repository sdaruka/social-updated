<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Post;
use Illuminate\Support\Facades\Log;

class PublishScheduledPosts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $posts = Post::where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())
            ->get();

        foreach ($posts as $post) {
            $this->dispatchJobs($post);
        }
    }

    /**
     * Dispatch individual publishing jobs for each account associated with the post.
     */
    protected function dispatchJobs(Post $post)
    {
        // Update status to processing so it's not picked up again by the next run
        $post->update(['status' => 'processing']);
        
        $platformAccounts = $post->platform_accounts ?? [];
        $accounts = \App\Models\SocialAccount::whereIn('id', $platformAccounts)->get();

        if ($accounts->isEmpty()) {
            Log::warning("PublishScheduledPosts: No accounts found for Post {$post->id}");
            $post->update(['status' => 'failed']);
            return;
        }

        foreach ($accounts as $account) {
            PublishPostJob::dispatch($post, $account);
        }
        
        Log::info("PublishScheduledPosts: Dispatched " . $accounts->count() . " jobs for Post {$post->id}");
    }
}
