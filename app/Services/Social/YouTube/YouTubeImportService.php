<?php

namespace App\Services\Social\YouTube;

use Exception;
use Illuminate\Support\Facades\Log;

class YouTubeImportService
{
    public function downloadVideo($videoIdOrUrl, $savePath): array
    {
        $url = (filter_var($videoIdOrUrl, FILTER_VALIDATE_URL))
            ? $videoIdOrUrl
            : "https://www.youtube.com/watch?v=" . $videoIdOrUrl;

        $isWindows = PHP_OS_FAMILY === 'Windows';
        $binName = $isWindows ? 'yt-dlp.exe' : 'yt-dlp';
        $binPath = storage_path('app/bin/' . $binName);

        if (!file_exists($binPath)) {
            Log::warning("YouTube Import: yt-dlp binary not found at {$binPath}.");
            return ['success' => false, 'error' => "YouTube download binary missing on server ({$binName})."];
        }

        if (!$isWindows && !is_executable($binPath)) {
            @chmod($binPath, 0755);
        }

        $jsRuntimeArg = '';
        $qjsPath = storage_path('app/bin/qjs');
        if (!$isWindows && file_exists($qjsPath) && !is_executable($qjsPath)) {
            @chmod($qjsPath, 0755);
        }

        try {
            set_time_limit(0);

            $tmpDir = storage_path('app/yt_dlp_temp');
            if (!file_exists($tmpDir)) {
                @mkdir($tmpDir, 0755, true);
            }

            $prefix = $isWindows ? '' : "export TMPDIR=" . escapeshellarg($tmpDir) . " && ";

            $command = sprintf(
                '%s%s%s -f "best[ext=mp4][height<=720]/best[ext=mp4]/best" --no-progress --no-warnings --force-ipv4 -o %s %s',
                $prefix,
                escapeshellarg($binPath),
                $jsRuntimeArg,
                escapeshellarg($savePath),
                escapeshellarg($url)
            );

            $output = shell_exec($command . " 2>&1");

            $finalPath = $savePath;
            if (!file_exists($finalPath) && file_exists($savePath . ".mp4")) {
                $finalPath = $savePath . ".mp4";
            }

            if (file_exists($finalPath) && filesize($finalPath) > 0) {
                if ($finalPath !== $savePath) {
                    @rename($finalPath, $savePath);
                }
                return ['success' => true, 'path' => $savePath];
            }

            Log::error("YouTube Import Failed. FULL Output: " . $output);
            return ['success' => false, 'error' => 'yt-dlp failed to download video. Check server logs for full details.'];
        } catch (Exception $e) {
            Log::error("YouTube Import Exception: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}

