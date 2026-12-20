<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\UserDataExportNotification;
use App\Services\User\DataExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ExportUserDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly int $userId)
    {
    }

    public function handle(DataExportService $exportService): void
    {
        $user = User::find($this->userId);
        if (!$user) {
            Log::error("ExportUserDataJob: User not found: {$this->userId}");
            return;
        }

        Log::info("Starting data export for user {$user->id}");

        $zipPath = $exportService->export($user);

        if ($zipPath) {
            $user->notify(new UserDataExportNotification($zipPath));
            Log::info("Data export completed for user {$user->id}. Notification sent.");
        } else {
            Log::error("Data export failed for user {$user->id}");
        }
    }
}
