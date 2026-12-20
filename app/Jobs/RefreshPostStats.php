<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Post;
use App\Services\PostManagementService;
use Illuminate\Support\Facades\Log;

class RefreshPostStats implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, \App\Traits\HasStructuredLogs;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Find published posts from the last 30 days to keep it efficient
        $posts = Post::where('status', 'published')
            ->whereNotNull('results')
            ->where('created_at', '>=', now()->subDays(30))
            ->get();

        Log::info("RefreshPostStats: Dispatching stat refresh", $this->getLogContext([
            'post_count' => $posts->count()
        ]));

        foreach ($posts as $post) {
            // Dispatch individual job for each post
            // This prevents the main job from timing out if there are many posts
            RefreshSinglePostStats::dispatch($post);
        }
    }
}
