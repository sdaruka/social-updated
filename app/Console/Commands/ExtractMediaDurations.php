<?php

namespace App\Console\Commands;

use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class ExtractMediaDurations extends Command
{
    protected $signature = 'media:extract-durations {--force : Re-extract even if duration exists}';
    protected $description = 'Extract video durations for all media files';

    public function handle()
    {
        $query = Media::where('type', 'video');

        if (!$this->option('force')) {
            $query->whereNull('duration');
        }

        /** @var \Illuminate\Database\Eloquent\Collection|\App\Models\Media[] $videos */
        $videos = $query->get();

        if ($videos->isEmpty()) {
            $this->info('No videos found that need duration extraction.');
            return 0;
        }

        $this->info("Found {$videos->count()} videos to process...");
        $bar = $this->output->createProgressBar($videos->count());
        $bar->start();

        $success = 0;
        $failed = 0;

        foreach ($videos as $video) {
            try {
                $path = Storage::disk('public')->path($video->path);

                if (!file_exists($path)) {
                    $this->warn("\nFile not found: {$video->filename}");
                    $failed++;
                    continue;
                }

                $duration = $this->getVideoDuration($path);

                if ($duration > 0) {
                    $video->update(['duration' => $duration]);
                    $success++;
                } else {
                    $this->warn("\nFailed to extract duration for: {$video->filename}");
                    $failed++;
                }
            } catch (\Exception $e) {
                $this->error("\nError processing {$video->filename}: " . $e->getMessage());
                $failed++;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("✓ Success: {$success} videos");
        if ($failed > 0) {
            $this->warn("✗ Failed: {$failed} videos");
        }

        return 0;
    }

    protected function getFFmpegPath()
    {
        return env('FFMPEG_PATH', 'ffmpeg');
    }

    protected function getVideoDuration($path)
    {
        $ffmpeg = $this->getFFmpegPath();
        $cmd = "nice -n 10 \"{$ffmpeg}\" -threads 1 -i \"{$path}\" 2>&1";
        $output = shell_exec($cmd);

        if (preg_match('/Duration: (\d{2}):(\d{2}):(\d{2}(?:\.\d+)?)/', $output, $m)) {
            return ($m[1] * 3600) + ($m[2] * 60) + (float) $m[3];
        }

        // Log the FFmpeg output for debugging
        $this->warn("\nFFmpeg output snippet: " . substr($output, 0, 200));

        return 0;
    }
}
