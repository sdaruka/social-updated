<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;

class UpdateYtDlpCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'social:update-ytdlp';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Download or update the yt-dlp binary for YouTube imports';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting yt-dlp update...');

        $binPath = storage_path('app/bin/yt-dlp');
        if (PHP_OS_FAMILY === 'Windows') {
            $binPath .= '.exe';
        }
        $binDir = dirname($binPath);

        if (!File::exists($binDir)) {
            File::makeDirectory($binDir, 0755, true);
        }

        // Determine correct binary for OS/Arch
        $os = PHP_OS_FAMILY;
        $arch = php_uname('m');
        $binaryName = 'yt-dlp'; // Default zipapp

        if ($os === 'Linux') {
            if ($arch === 'aarch64') {
                $binaryName = 'yt-dlp_linux_aarch64';
            } else {
                $binaryName = 'yt-dlp_linux'; // Standalone x64
            }
        } elseif ($os === 'Darwin') {
            $binaryName = 'yt-dlp_macos';
        } elseif ($os === 'Windows') {
            $binaryName = 'yt-dlp.exe';
        }

        $url = "https://github.com/yt-dlp/yt-dlp/releases/latest/download/{$binaryName}";
        $this->info("Detected OS: $os ($arch). Downloading standalone binary from: $url");

        try {
            // Use stream to download large file
            $source = fopen($url, 'r');
            $dest = fopen($binPath, 'w');

            if (!$source) {
                $this->error("Failed to open download URL.");
                return 1;
            }

            stream_copy_to_stream($source, $dest);
            fclose($source);
            fclose($dest);

            // Make executable
            chmod($binPath, 0755);

            $this->info("Successfully updated yt-dlp at: $binPath");

            // Verify version with custom TMPDIR
            $tmpDir = storage_path('app/yt_dlp_temp');
            if (!File::exists($tmpDir)) {
                File::makeDirectory($tmpDir, 0755, true);
            }

            $cmd = "export TMPDIR=" . escapeshellarg($tmpDir) . " && " . escapeshellarg($binPath) . " --version 2>&1";
            $output = shell_exec($cmd);

            if (strpos($output, 'error') !== false || strpos($output, 'failed') !== false) {
                $this->warn("Version check warning: " . trim($output));
                $this->info("The binary was downloaded successfully, but execution test failed. This might be due to server restrictions.");
            } else {
                $this->info("Current version: " . trim($output));
            }

        } catch (\Exception $e) {
            $this->error("Update failed: " . $e->getMessage());
            return 1;
        }

        return 0;
    }
}
