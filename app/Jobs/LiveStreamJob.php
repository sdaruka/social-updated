<?php

namespace App\Jobs;

use App\Models\Media;
use App\Models\SocialAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class LiveStreamJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $media;
    public $rtmpUrl;
    public $rtmpUrls;
    public $shouldLoop;
    public $accountId;
    public $accountIds;
    public $groupId;
    public $timeout = 14400; // 4 hours
    public $tries = 1; // Do not retry long-running FFmpeg jobs
    public $maxExceptions = 1;
    // public $connection = 'database'; // Force bypassing Redis/Horizon
    public $onQueue = 'streams'; // Moved from streams queue for shared hosting

    public function __construct($media, string|array $rtmpUrl, bool $shouldLoop = false, $accountId = null, ?array $accountIds = null, ?string $groupId = null)
    {
        $this->media = $media;
        $this->rtmpUrls = array_values(array_filter(array_unique(array_map(
            static fn ($url) => trim((string) $url),
            is_array($rtmpUrl) ? $rtmpUrl : [$rtmpUrl]
        ))));
        $this->rtmpUrl = $this->rtmpUrls[0] ?? '';
        $this->shouldLoop = $shouldLoop;
        $this->accountId = $accountId;
        $mergedAccountIds = is_array($accountIds) ? $accountIds : [];
        if ($accountId !== null) {
            $mergedAccountIds[] = $accountId;
        }
        $this->accountIds = array_values(array_unique(array_map('intval', array_filter($mergedAccountIds))));
        $this->groupId = $groupId;
    }

    public function handle()
    {
        $isPlaylist = $this->media instanceof \Illuminate\Database\Eloquent\Collection;

        if ($isPlaylist && $this->media->count() === 1) {
            $isPlaylist = false;
            $this->media = $this->media->first();
        }

        $inputPath = null;
        $playlistFile = null;

        if ($isPlaylist) {
            $playlistFile = storage_path('app/temp/' . uniqid('playlist_') . '.txt');
            @mkdir(dirname($playlistFile), 0755, true);
            $playlistContent = '';
            foreach ($this->media as $mediaItem) {
                $filePath = Storage::disk('public')->path($mediaItem->path);
                if (file_exists($filePath)) {
                    $playlistContent .= "file '" . str_replace("'", "'\\''", $filePath) . "'\n";
                }
            }
            file_put_contents($playlistFile, $playlistContent);
            $inputPath = $playlistFile;
            Log::info("LiveStreamJob: Playlist created", ['count' => $this->media->count()]);
        } else {
            $inputPath = Storage::disk('public')->path($this->media->path);
            Log::info("LiveStreamJob: Single video", ['path' => $inputPath]);
        }

        if (!$inputPath || !file_exists($inputPath)) {
            Log::error("LiveStreamJob: Input file(s) NOT FOUND");
            return;
        }

        $ffmpeg = env('FFMPEG_PATH', 'ffmpeg');
        $cmd = ['nice', '-n', '10', $ffmpeg, '-threads', '1', '-re'];

        if ($this->shouldLoop) {
            $cmd[] = '-stream_loop';
            $cmd[] = '-1';
        }

        if ($isPlaylist) {
            $cmd[] = '-f';
            $cmd[] = 'concat';
            $cmd[] = '-safe';
            $cmd[] = '0';
            $cmd[] = '-i';
            $cmd[] = $playlistFile;
        } else {
            $cmd[] = '-i';
            $cmd[] = $inputPath;
        }

        $cmd = array_merge($cmd, [
            '-c:v',
            'copy',
            '-c:a',
            'copy',
        ]);

        if (count($this->rtmpUrls) > 1) {
            $teeTargets = implode('|', array_map(
                static fn ($url) => '[f=flv:onfail=ignore]' . $url,
                $this->rtmpUrls
            ));
            $cmd = array_merge($cmd, [
                '-f',
                'tee',
                $teeTargets,
            ]);
        } else {
            $cmd = array_merge($cmd, [
                '-f',
                'flv',
                $this->rtmpUrl,
            ]);
        }

        Log::info("LiveStreamJob: Starting FFmpeg", ['cmd' => implode(' ', $cmd)]);

        $process = new Process($cmd);
        $process->setTimeout($this->timeout);
        $process->setIdleTimeout(null); // Don't time out on inactivity

        try {
            $process->start();
            $pid = $process->getPid();

            if (!empty($this->accountIds)) {
                $pidDir = storage_path('app/live_streams');
                @mkdir($pidDir, 0755, true);
                foreach ($this->accountIds as $streamAccountId) {
                    $pidFile = "$pidDir/account_{$streamAccountId}.pid";
                    file_put_contents($pidFile, $pid);
                }
                if (!empty($this->groupId)) {
                    $groupPidFile = "$pidDir/group_{$this->groupId}.pid";
                    file_put_contents($groupPidFile, $pid);
                }
                Log::info("LiveStreamJob: Process started", ['pid' => $pid]);
            }

            // Sync wait for the process to finish
            $process->wait(function ($type, $buffer) {
                if ($type === Process::ERR) {
                    if (str_contains($buffer, 'Error') || str_contains($buffer, 'failed')) {
                        Log::error("FFmpeg Log: " . $buffer);
                    }
                }
            });

        } catch (\Exception $e) {
            Log::error("Live Stream Exception: " . $e->getMessage());
        } finally {
            // Cleanup PID file
            if (!empty($this->accountIds)) {
                foreach ($this->accountIds as $streamAccountId) {
                    $pidFile = storage_path("app/live_streams/account_{$streamAccountId}.pid");
                    if (file_exists($pidFile)) {
                        @unlink($pidFile);
                    }
                }
                if (!empty($this->groupId)) {
                    $groupPidFile = storage_path("app/live_streams/group_{$this->groupId}.pid");
                    if (file_exists($groupPidFile)) {
                        @unlink($groupPidFile);
                    }
                }
            }

            // Cleanup temporary playlist file
            if (isset($playlistFile) && $playlistFile && file_exists($playlistFile)) {
                @unlink($playlistFile);
            }
        }
    }
}
