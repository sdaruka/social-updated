<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Post;
use App\Services\PostManagementService;
use Illuminate\Support\Facades\Log;

class RefreshSocialStats extends Command
{
    protected $signature = 'social:refresh-stats';
    protected $description = 'Refresh stats for published posts from the last 7 days';

    protected $postManagementService;

    public function __construct(PostManagementService $postManagementService)
    {
        parent::__construct();
        $this->postManagementService = $postManagementService;
    }

    public function handle()
    {
        $this->info('Starting social stats refresh...');

        // Find posts published in the last 7 days
        // (You can adjust this to 30 days if you want)
        $posts = Post::where('status', 'published')
                     ->where('created_at', '>=', now()->subDays(7))
                     ->get();

        $bar = $this->output->createProgressBar(count($posts));
        $updatedCount = 0;

        foreach ($posts as $post) {
            try {
                if ($this->postManagementService->refreshPostStats($post)) {
                    $updatedCount++;
                }
            } catch (\Exception $e) {
                Log::warning("Auto-Refresh failed for Post {$post->id}: " . $e->getMessage());
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Refreshed stats for {$updatedCount} posts.");
    }
}