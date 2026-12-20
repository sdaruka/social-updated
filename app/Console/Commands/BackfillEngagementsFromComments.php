<?php

namespace App\Console\Commands;

use App\Models\Comment;
use Illuminate\Console\Command;

class BackfillEngagementsFromComments extends Command
{
    protected $signature = 'inbox:backfill';
    protected $description = 'Create engagement records for all existing comments';

    public function handle()
    {
        $comments = Comment::whereDoesntHave('engagement')->get();
        $count = $comments->count();

        $this->info("Found {$count} comments without engagements. Starting backfill...");

        $bar = $this->output->createProgressBar($count);
        $bar->start();

        foreach ($comments as $comment) {
            try {
                if (!$comment->socialAccount || !$comment->socialAccount->user) {
                    continue;
                }
                $comment->syncEngagement();
            } catch (\Exception $e) {
                $this->error("\nFailed to sync comment ID {$comment->id}: " . $e->getMessage());
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Backfill complete!");
    }
}
