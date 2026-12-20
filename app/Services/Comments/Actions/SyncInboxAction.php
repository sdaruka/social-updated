<?php

namespace App\Services\Comments\Actions;

use App\Jobs\SyncCommentsJob;

class SyncInboxAction
{
    /**
     * Handle the sync inbox action.
     *
     * @param int $userId
     * @return void
     */
    public function handle(int $userId): void
    {
        SyncCommentsJob::dispatch($userId);
    }
}
