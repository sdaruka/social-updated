<?php

namespace App\Jobs;

use App\Models\Post;
use App\Services\PostManagementService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RefreshSinglePostStats implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $post;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 3;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 120;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 90, 180];
    }

    /**
     * The unique ID of the job.
     * Prevents multiple jobs for the same post accumulating in the queue.
     */
    public function uniqueId(): string
    {
        return (string) $this->post->id;
    }

    /**
     * Create a new job instance.
     */
    public function __construct(Post $post)
    {
        $this->post = $post;
    }

    /**
     * Execute the job.
     */
    public function handle(PostManagementService $postManagementService): void
    {
        try {
            // Log::info("RefreshSinglePostStats: Processing Post {$this->post->id}");
            $postManagementService->refreshPostStats($this->post);
        } catch (\Throwable $e) {
            Log::error("RefreshSinglePostStats Job Failed for Post {$this->post->id}: " . $e->getMessage());
            throw $e; // Throw to trigger retry
        }
    }
}
