<?php

namespace App\Jobs;

use App\Models\Media;
use App\Models\SocialAccount;
use App\Services\Social\YouTubeService;
use App\Services\Social\TikTokService;
use App\Services\Social\FacebookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImportMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, \App\Traits\HasStructuredLogs;

    protected $media;
    protected $socialAccount;
    protected $externalMediaId;
    protected $metadata;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 3600; // 1 Hour

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 1;

    /**
     * Create a new job instance.
     *
     * @param Media $media The placeholder media record
     * @param SocialAccount $socialAccount The account to import from
     * @param string $externalMediaId The ID on the platform (e.g. YouTube Video ID)
     * @param array $metadata Extra data like title, thumbnail_url, etc.
     */
    public function __construct(Media $media, SocialAccount $socialAccount, $externalMediaId, $metadata = [])
    {
        $this->media = $media;
        $this->socialAccount = $socialAccount;
        $this->externalMediaId = $externalMediaId;
        $this->metadata = $metadata;
    }

    /**
     * Execute the job.
     */
    public function handle(YouTubeService $youtube, TikTokService $tiktok, FacebookService $facebook)
    {
        $provider = $this->socialAccount->provider;
        $context = $this->getLogContext();
        Log::info('ImportJob started', $context);

        try {
            // Prevent timeout in worker
            set_time_limit(0);

            $tempPath = null;
            $downloadedLocally = false;

            // 1. Prepare Temp Path
            $isYouTube = ($provider === 'youtube' || ($provider === 'google' && ($this->socialAccount->metadata['type'] ?? '') === 'youtube_channel'));

            $tempDir = storage_path('app/temp_imports');
            if (!file_exists($tempDir)) {
                @mkdir($tempDir, 0755, true);
            }

            // Generate filename based on provider info
            $tempPath = $tempDir . DIRECTORY_SEPARATOR . 'import_' . uniqid() . '.mp4';

            // Determine URL to download
            $downloadUrl = $this->metadata['source_url'] ?? null;

            // If no explicit URL but it's YouTube, use the external ID
            if (!$downloadUrl && $isYouTube) {
                $downloadUrl = "https://www.youtube.com/watch?v=" . $this->externalMediaId;
            }

            // 2. Download via yt-dlp (Generic for all supported platforms)
            if ($downloadUrl) {
                Log::info('ImportJob downloading media', array_merge($context, [
                    'source_url' => $downloadUrl,
                ]));

                // Use the YouTubeService's downloader which wraps yt-dlp
                $downloadResult = $youtube->downloadVideo($downloadUrl, $tempPath);

                if ($downloadResult['success']) {
                    $downloadedLocally = true;
                } else {
                    throw new \Exception($downloadResult['error'] ?? "Download failed via yt-dlp");
                }
            } else {
                throw new \Exception("No download URL provided for provider {$provider}.");
            }

            // 3. Process Downloaded File
            if ($downloadedLocally && file_exists($tempPath) && filesize($tempPath) > 0) {

                // Detect Mime
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $tempPath);
                finfo_close($finfo);

                $extension = 'mp4'; // Default for YT

                // Generate Filename from Metadata or ID
                $title = $this->metadata['title'] ?? 'imported_' . $this->externalMediaId;
                $slug = Str::slug($title);
                if (empty($slug))
                    $slug = 'imported_' . $this->externalMediaId;
                $slug = Str::limit($slug, 100, '');
                $filename = $slug . '_' . Str::random(5) . '.' . $extension;

                $finalPath = "media/" . $this->media->user_id . "/" . $filename;

                Log::info("ImportJob: Saving to storage: {$finalPath}");

                // Move to Storage
                Storage::disk('public')->put($finalPath, fopen($tempPath, 'r'));
                @unlink($tempPath);

                // Update Media Record
                $this->media->update([
                    'filename' => $filename,
                    'path' => $finalPath,
                    'mime_type' => $mimeType,
                    'size' => Storage::disk('public')->size($finalPath),
                    'status' => 'ready', // or 'processed' depends on your app logic
                    'processed_at' => now(), // Mark as done
                    'error_message' => null
                ]);

                Log::info('ImportJob completed', $context);

                // Optionally dispatch processing job if you need thumbnails/transcoding
                \App\Jobs\ProcessMedia::dispatch($this->media);

            } else {
                throw new \Exception("Downloaded file missing or empty.");
            }

        } catch (\Exception $e) {
            Log::error('ImportJob failed', array_merge($context, [
                'error' => $e->getMessage(),
            ]));
            $this->media->update([
                'status' => 'failed',
                'error_message' => $e->getMessage()
            ]);

            if (isset($tempPath) && file_exists($tempPath)) {
                @unlink($tempPath);
            }
        }
    }
}

