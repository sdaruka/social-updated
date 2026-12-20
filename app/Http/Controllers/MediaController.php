<?php

namespace App\Http\Controllers;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Pion\Laravel\ChunkUpload\Receiver\FileReceiver;
use Pion\Laravel\ChunkUpload\Handler\HandlerFactory;
use App\Jobs\ProcessMedia;
use App\Services\FacebookService;
use App\Services\YouTubeService;
use App\Services\TikTokService;
use Exception;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;

class MediaController extends Controller
{
    protected $facebookService;
    protected $youtubeService;
    protected $tiktokService;

    public function __construct(
        FacebookService $facebookService,
        YouTubeService $youtubeService,
        TikTokService $tiktokService
    ) {
        $this->facebookService = $facebookService;
        $this->youtubeService = $youtubeService;
        $this->tiktokService = $tiktokService;
    }
    /**
     * Start "Simulated Live" Stream
     */
    public function stream(Request $request, Media $media)
    {
        $request->validate([
            'account_id' => 'required|exists:social_accounts,id',
            'title' => 'required|string|max:100',
            'description' => 'nullable|string',
            'should_loop' => 'boolean'
        ]);

        if ($media->user_id != Auth::id())
            abort(403);
        if ($media->type !== 'video')
            return response()->json(['error' => 'Only video files can be streamed.'], 422);

        $account = \App\Models\SocialAccount::where('user_id', Auth::id())
            ->where('id', $request->account_id)
            ->firstOrFail();

        try {
            $rtmpUrl = null;
            $startResponse = [];

            if ($account->provider === 'facebook') {
                $res = $this->facebookService->createLiveVideo($account, $request->title, $request->description);
                if (!$res['success'])
                    throw new Exception($res['error']);
                $rtmpUrl = $res['data']['stream_url'];
                $startResponse = $res['data'];
            } elseif (($account->provider === 'youtube' || $account->provider === 'google')) {
                // Ensure we use the proper service if 'google' provider maps to YouTubeService 
                // (Assumed based on previous context, user has 'can_import_youtube')
                $res = $this->youtubeService->createLiveBroadcast($account, $request->title, $request->description ?? '');
                if (!$res['success'])
                    throw new Exception($res['error']);
                $rtmpUrl = $res['data']['stream_url'];
                $startResponse = $res['data'];
            } else {
                return response()->json(['error' => 'Provider not supported for Live Streaming'], 400);
            }

            if (!$rtmpUrl)
                throw new Exception("Failed to retrieve RTMP URL.");

            // Dispatch FFmpeg Job
            \App\Jobs\LiveStreamJob::dispatch($media, $rtmpUrl, $request->boolean('should_loop', false));

            return response()->json([
                'success' => true,
                'message' => 'Live Stream Started! It may take a minute to appear online.',
                'details' => $startResponse
            ]);

        } catch (Exception $e) {
            Log::error("Stream Init Failed: " . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Create Broadcast for External Streaming (OBS/Mobile)
     */
    public function createBroadcast(Request $request)
    {
        $request->validate([
            'account_id' => 'required|exists:social_accounts,id',
            'title' => 'required|string|max:100',
            'description' => 'nullable|string'
        ]);

        $account = \App\Models\SocialAccount::where('user_id', Auth::id())
            ->where('id', $request->account_id)
            ->firstOrFail();

        try {
            $rtmpFull = null;
            $responseData = [];

            if ($account->provider === 'facebook') {
                $res = $this->facebookService->createLiveVideo($account, $request->title, $request->description);
                if (!$res['success'])
                    throw new Exception($res['error']);
                $rtmpFull = $res['data']['stream_url']; // FB returns full RTMP url
                $responseData = $res['data'];
            } elseif (($account->provider === 'youtube' || $account->provider === 'google')) {
                $res = $this->youtubeService->createLiveBroadcast($account, $request->title, $request->description ?? '');
                if (!$res['success'])
                    throw new Exception($res['error']);
                $rtmpFull = $res['data']['stream_url'];
                $responseData = $res['data'];
            } else {
                return response()->json(['error' => 'Provider not supported for Live Streaming'], 400);
            }

            // Parse RTMP logic for UI (Server vs Key)
            $serverUrl = $rtmpFull;
            $streamKey = '';

            // YouTube: rtmp://a.rtmp.youtube.com/live2/xxxx-xxxx...
            // Facebook: rtmp://rtmp-api.facebook.com:80/rtmp/1234...

            // Common pattern: Last segment is key
            $lastSlash = strrpos($rtmpFull, '/');
            if ($lastSlash !== false) {
                $serverUrl = substr($rtmpFull, 0, $lastSlash + 1); // e.g. rtmp://.../live2/
                $streamKey = substr($rtmpFull, $lastSlash + 1);
            }

            // Special case logic if needed (YouTube typically separates them clearly in structure, but our service returned joined string)

            return response()->json([
                'success' => true,
                'message' => 'Broadcast Created! Use these details in your streaming software.',
                'server_url' => $serverUrl,
                'stream_key' => $streamKey,
                'rtmp_full' => $rtmpFull,
                'details' => $responseData
            ]);

        } catch (Exception $e) {
            Log::error("Broadcast Create Failed: " . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Stream Playlist (Multiple videos sequentially)
     */
    public function streamPlaylist(Request $request)
    {
        $request->validate([
            'account_id' => 'required|exists:social_accounts,id',
            'title' => 'required|string|max:100',
            'description' => 'nullable|string',
            'should_loop' => 'boolean',
            'media_ids' => 'required|array|min:1',
            'media_ids.*' => 'required|exists:media,id'
        ]);

        // Fetch all media and verify ownership
        $mediaItems = Media::whereIn('id', $request->media_ids)
            ->where('user_id', Auth::id())
            ->where('type', 'video')
            ->whereNotNull('processed_at')
            ->get();

        if ($mediaItems->count() !== count($request->media_ids)) {
            return response()->json(['error' => 'One or more videos not found or not accessible'], 403);
        }

        // IMPORTANT: Preserve user selection order
        $orderedMedia = collect($request->media_ids)->map(function ($id) use ($mediaItems) {
            return $mediaItems->firstWhere('id', $id);
        })->filter()->values(); // Remove nulls and re-index

        // Convert back to Eloquent Collection
        $orderedMedia = new \Illuminate\Database\Eloquent\Collection($orderedMedia->all());

        $account = \App\Models\SocialAccount::where('user_id', Auth::id())
            ->where('id', $request->account_id)
            ->firstOrFail();

        try {
            $rtmpUrl = null;
            $startResponse = [];

            Log::info("MediaController: Starting streamPlaylist", ['count' => $orderedMedia->count()]);

            if ($account->provider === 'facebook') {
                $res = $this->facebookService->createLiveVideo($account, $request->title, $request->description);
                if (!$res['success'])
                    throw new Exception($res['error']);
                $rtmpUrl = $res['data']['stream_url'];
                $startResponse = $res['data'];
            } elseif (($account->provider === 'youtube' || $account->provider === 'google')) {
                Log::info("MediaController: Calling YouTubeService::createLiveBroadcast");
                $res = $this->youtubeService->createLiveBroadcast($account, $request->title, $request->description ?? '');
                if (!$res['success']) {
                    Log::error("MediaController: createLiveBroadcast failed", ['error' => $res['error']]);
                    throw new Exception($res['error']);
                }
                $rtmpUrl = $res['data']['stream_url'];
                $startResponse = $res['data'];
            } else {
                return response()->json(['error' => 'Provider not supported for Live Streaming'], 400);
            }

            if (!$rtmpUrl)
                throw new Exception("Failed to retrieve RTMP URL.");

            // Dispatch FFmpeg Job with Playlist (ordered)
            Log::info("MediaController: Dispatching LiveStreamJob");
            \App\Jobs\LiveStreamJob::dispatch($orderedMedia, $rtmpUrl, $request->boolean('should_loop', false), $account->id)->onQueue('default');

            Log::info("MediaController: Stream started successfully");

            return response()->json([
                'success' => true,
                'message' => 'Playlist Stream Started! ' . $orderedMedia->count() . ' videos will play sequentially.',
                'details' => [
                    'broadcast_id' => $startResponse['id'] ?? $startResponse['broadcast_id'] ?? null,
                    'live_chat_id' => $startResponse['live_chat_id'] ?? null,
                    'share_url' => $startResponse['share_url'] ?? null,
                    'stream_url' => $startResponse['stream_url'] ?? null
                ]
            ]);

        } catch (Exception $e) {
            Log::error("Playlist Stream Init Failed: " . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function endBroadcast(Request $request)
    {
        try {
            $request->validate([
                'broadcast_id' => 'required|string',
                'account_id' => 'required|integer'
            ]);

            $account = \App\Models\SocialAccount::where('user_id', Auth::id())
                ->where('id', $request->account_id)
                ->firstOrFail();
            $broadcastId = $request->broadcast_id;
            $accountId = $request->account_id;

            // --- Server Side Process Kill ---
            $pidFile = storage_path("app/live_streams/account_{$accountId}.pid");
            if (file_exists($pidFile)) {
                $pid = trim(file_get_contents($pidFile));
                if (is_numeric($pid)) {
                    Log::info("Attempting to kill FFmpeg process", ['pid' => $pid, 'account_id' => $accountId]);

                    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                        exec("taskkill /F /PID $pid");
                    } else {
                        exec("kill -9 $pid");
                    }
                }
                @unlink($pidFile);
            }

            if ($account->provider === 'youtube') {
                $youtubeService = new YouTubeService($account->token);

                // Transition broadcast to complete
                try {
                    $result = $youtubeService->transitionBroadcast($broadcastId, 'complete');
                    Log::info("YouTube broadcast ended", ['broadcast_id' => $broadcastId, 'result' => $result]);
                } catch (Exception $e) {
                    Log::warning("YouTube transition failed (might already be ended): " . $e->getMessage());
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Broadcast and server process ended successfully'
                ]);
            } elseif ($account->provider === 'facebook') {
                // Facebook doesn't require manual end - stream ends when FFmpeg stops
                return response()->json([
                    'success' => true,
                    'message' => 'Facebook server process terminated'
                ]);
            }

            return response()->json(['success' => false, 'error' => 'Provider not supported'], 400);

        } catch (Exception $e) {
            Log::error("End Broadcast Failed: " . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function getLiveChat(Request $request)
    {
        try {
            $request->validate([
                'live_chat_id' => 'required|string',
                'account_id' => 'required|integer',
                'page_token' => 'nullable|string'
            ]);

            $account = \App\Models\SocialAccount::where('user_id', Auth::id())
                ->where('id', $request->account_id)
                ->firstOrFail();

            if ($account->provider !== 'youtube') {
                return response()->json(['success' => false, 'error' => 'Only YouTube chats supported'], 400);
            }

            $youtubeService = new YouTubeService($account->token);
            $result = $youtubeService->getLiveChatMessages($request->live_chat_id, $request->page_token);

            return response()->json([
                'success' => true,
                'messages' => $result['items'] ?? [],
                'nextPageToken' => $result['nextPageToken'] ?? null,
                'pollingInterval' => $result['pollingIntervalMillis'] ?? 5000
            ]);

        } catch (Exception $e) {
            Log::error("Live Chat Fetch Failed: " . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function sendLiveChat(Request $request)
    {
        try {
            $request->validate([
                'live_chat_id' => 'required|string',
                'account_id' => 'required|integer',
                'message' => 'required|string|max:200'
            ]);

            $account = \App\Models\SocialAccount::where('user_id', Auth::id())
                ->where('id', $request->account_id)
                ->firstOrFail();

            if ($account->provider !== 'youtube') {
                return response()->json(['success' => false, 'error' => 'Only YouTube chats supported'], 400);
            }

            $youtubeService = new YouTubeService($account->token);
            $result = $youtubeService->sendLiveChatMessage($request->live_chat_id, $request->message);

            return response()->json([
                'success' => true,
                'message' => 'Message sent successfully',
                'details' => $result
            ]);

        } catch (Exception $e) {
            Log::error("Live Chat Send Failed: " . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * List media items
     */
    public function index(Request $request)
    {
        if ($request->has('json')) {
            $query = Auth::user()->media();
            if ($request->has('type')) {
                $type = $request->type;
                $query->where(function ($q) use ($type) {
                    $q->where('type', $type);
                    if ($type === 'image') {
                        $q->orWhereNull('type');
                    }
                });
            }
            return $query->latest()->get();
        }

        $mediaItems = Auth::user()
            ->media()
            ->latest()
            ->paginate(20);

        return view('media.index', compact('mediaItems'));
    }
    /**
     * Poll processing state
     */
    public function status(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:media,id'
        ]);

        $mediaItems = Auth::user()
            ->media()
            ->whereIn('id', $request->ids)
            ->get();

        $response = [];

        foreach ($mediaItems as $media) {
            $response[$media->id] = [
                'is_processed' => $media->is_processed,
                'thumbnail_url' => $media->thumbnail_url,
                'url' => $media->url,
            ];
        }

        return response()->json($response);
    }

    /**
     * Download media file
     */
    public function download(Media $media)
    {
        if ($media->user_id != Auth::id()) {
            abort(403);
        }

        return response()->download(storage_path('app/public/' . $media->path), $media->filename);
    }

    /**
     * Standard upload (fallback)
     */
    public function store(Request $request)
    {
        try {
            $request->validate([
                'files' => 'required|array',
                'files.*' => 'file|max:1048576|mimes:jpeg,png,jpg,gif,svg,webp,heic,heif,mp4,mov,avi,wmv,webm,mkv,3gp,ts'
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Media Upload Validation Failed', [
                'errors' => $e->errors(),
                'request' => $request->all(),
                'files_count' => count($request->file('files') ?? [])
            ]);
            throw $e;
        }

        $uploadedMedia = [];
        foreach ($request->file('files') as $file) {
            $uploadedMedia[] = $this->saveUploadedFile($file);
        }

        if ($request->expectsJson()) {
            return response()->json($uploadedMedia);
        }

        return back()->with('success', 'Upload complete.');
    }

    /**
     * Resumable.js chunk upload
     */
    public function upload(Request $request, FileReceiver $receiver)
    {
        if (!$receiver->isUploaded()) {
            return response()->json(['error' => 'Upload failed'], 422);
        }

        $save = $receiver->receive();

        if ($save->isFinished()) {
            return $this->saveFile($save->getFile());
        }

        $handler = $save->handler();

        return response()->json([
            'done' => $handler->getPercentageDone(),
            'status' => true
        ]);
    }

    /**
     * Save Resumable.js finished file
     */
    protected function saveFile(\Illuminate\Http\UploadedFile $file)
    {
        return $this->saveUploadedFile($file, true);
    }

    /**
     * Save uploaded file to DB + dispatch processing
     */
    protected function saveUploadedFile($file, $json = false)
    {
        $path = $file->store("media/" . Auth::id(), "public");

        $media = Media::create([
            'user_id' => Auth::id(),
            'filename' => $file->getClientOriginalName(),
            'path' => $path,
            'url' => Storage::url($path),
            'mime_type' => $file->getMimeType(),
            'type' => str_contains($file->getMimeType(), 'video') ? 'video' : 'image',
            'size' => $file->getSize(),
            'watermark_text' => auth()->user()->watermark_enabled ? auth()->user()->watermark_text : null,
        ]);

        // Launch FFmpeg job if video
        ProcessMedia::dispatch($media);

        if ($json) {
            return response()->json([
                'id' => $media->id,
                'filename' => $media->filename,
                'path' => $path,
                'url' => $media->url,
                'type' => $media->type,
                'size' => $media->size,
                'duration' => $media->duration,
            ]);
        }

        return $media;
    }

    /**
     * Rename media file
     */
    public function update(Request $request, Media $media)
    {
        if ($media->user_id != Auth::id())
            abort(403);

        $request->validate([
            'filename' => 'required|string|max:255'
        ]);

        $media->update([
            'filename' => $request->filename,
        ]);

        return response()->json([
            'message' => 'Renamed successfully.',
            'filename' => $media->filename
        ]);
    }

    /**
     * Delete media file
     */
    public function destroy(Request $request, Media $media)
    {
        if ($media->user_id != Auth::id())
            abort(403);

        // Check if media is used in any posts
        if ($media->posts()->exists()) {
            $message = 'This file is used in ' . $media->posts()->count() . ' post(s). Please remove it from posts first.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }
            return back()->withErrors(['error' => $message]);
        }

        // Check if file exists before attempting deletion
        if (Storage::disk('public')->exists($media->path)) {
            Storage::disk('public')->delete($media->path);
        }

        if ($media->thumbnail_path && Storage::disk('public')->exists($media->thumbnail_path)) {
            Storage::disk('public')->delete($media->thumbnail_path);
        }

        $media->delete();

        // Return JSON for AJAX requests
        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'File deleted successfully.'
            ]);
        }

        return back()->with('success', 'File deleted.');
    }

    public function updateImage(Request $request, Media $media)
    {
        // ... (Existing updateImage logic)
    }

    /**
     * List media from a social account (for import)
     */
    public function socialMediaList(Request $request)
    {
        $request->validate([
            'account_id' => 'required|integer|exists:social_accounts,id'
        ]);

        $account = Auth::user()->allAccessibleSocialAccounts()->where('id', $request->account_id)->first();
        if (!$account)
            abort(404, 'Social account not found or unauthorized.');

        if ($account->provider === 'facebook' || $account->provider === 'instagram') {
            if ($account->provider === 'facebook') {
                $result = $this->facebookService->getFacebookPageMedia($account);
            } else {
                $result = $this->facebookService->getInstagramMedia($account);
            }

            if ($result['success']) {
                $data = array_map(function ($m) {
                    if (isset($m['thumbnail_url'])) {
                        $m['thumbnail_url'] = \App\Http\Controllers\Api\AttachmentProxyController::proxify($m['thumbnail_url']);
                    }
                    if (isset($m['media_url'])) {
                        $m['media_url'] = \App\Http\Controllers\Api\AttachmentProxyController::proxify($m['media_url']);
                    }
                    return $m;
                }, $result['data']);
                return response()->json($data);
            }
            return response()->json(['error' => $result['error']], 422);
        }

        if ($account->provider === 'youtube' || ($account->provider === 'google' && ($account->metadata['type'] ?? '') === 'youtube_channel')) {
            if (!Auth::user()->can_import_youtube) {
                return response()->json(['error' => 'YouTube import is not enabled for your account. Please contact admin.'], 403);
            }
            $result = $this->youtubeService->listVideos($account);
            if ($result['success']) {
                $mapped = array_map(function ($v) {
                    return [
                        'id' => $v['id'],
                        'caption' => $v['title'],
                        'media_type' => 'VIDEO',
                        'thumbnail_url' => $v['thumbnail_url'],
                        'permalink' => $v['permalink'],
                        'timestamp' => $v['published_at'],
                        'media_product_type' => 'VIDEO'
                    ];
                }, $result['data']);
                return response()->json($mapped);
            }
            return response()->json(['error' => $result['error']], 422);
        }

        if ($account->provider === 'tiktok') {
            $result = $this->tiktokService->listVideos($account);
            if ($result['success']) {
                $mapped = array_map(function ($v) {
                    return [
                        'id' => $v['id'],
                        'caption' => $v['title'],
                        'media_type' => 'VIDEO',
                        // TikTok V2 API thumbnail is hard to get directly from list, but it has 'cover_image_url' in 'query'
                        // For list, it might be missing. If missing, we'll try to use a placeholder or the user will see a video icon.
                        'thumbnail_url' => $v['cover_image_url'] ?? '',
                        'permalink' => $v['share_url'] ?? '',
                        'timestamp' => $v['create_time'],
                        'media_product_type' => 'VIDEO'
                    ];
                }, $result['data'] ?? []);
                return response()->json($mapped);
            }
            return response()->json(['error' => $result['error']], 422);
        }

        return response()->json(['error' => 'Provider not supported for import yet.'], 422);
    }

    /**
     * Import media from Social Platforms (Official API)
     */
    public function importFromSocial(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'account_id' => 'required|integer|exists:social_accounts,id',
            'media_id' => 'required|string',
        ]);

        $account = Auth::user()->allAccessibleSocialAccounts()->where('id', $request->account_id)->first();
        if (!$account) {
            abort(404, 'Social account not found or unauthorized.');
        }

        try {
            $details = $this->fetchSocialMediaDetails($account, $request->media_id);
            if (!$details['success']) {
                return response()->json(['success' => false, 'message' => 'API Error: ' . ($details['error'] ?? 'Unknown')], 422);
            }

            $downloadResult = $this->downloadSocialMediaFile($account, $request->media_id, $details['data']);
            if (!$downloadResult['success']) {
                return response()->json(['success' => false, 'message' => $downloadResult['message']], 422);
            }

            $media = $this->processAndSaveImportedMedia($account, $request->media_id, $details['data'], $downloadResult['tempPath']);

            return response()->json([
                'success' => true,
                'message' => 'Imported successfully. Processing started.',
                'media' => $media
            ]);

        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    private function fetchSocialMediaDetails($account, string $mediaId): array
    {
        if ($account->provider === 'facebook' || $account->provider === 'instagram') {
            return $this->facebookService->getMediaDetails($account, $mediaId);
        } elseif ($account->provider === 'youtube' || ($account->provider === 'google' && ($account->metadata['type'] ?? '') === 'youtube_channel')) {
            if (!Auth::user()->can_import_youtube) {
                return ['success' => false, 'error' => 'YouTube import is not enabled for your account. Please contact admin.'];
            }
            return $this->youtubeService->getVideoDetails($account, $mediaId);
        } elseif ($account->provider === 'tiktok') {
            return $this->tiktokService->getVideoDetails($account, $mediaId);
        }

        return ['success' => false, 'error' => 'Provider not supported for import yet.'];
    }

    private function downloadSocialMediaFile($account, string $mediaId, array $mediaData): array
    {
        $remoteUrl = $mediaData['media_url'] ?? null;
        $isYouTube = ($account->provider === 'youtube' || ($account->provider === 'google' && ($account->metadata['type'] ?? '') === 'youtube_channel'));

        if ($isYouTube) {
            $ytDir = storage_path('app/yt_dlp_temp');
            if (!file_exists($ytDir)) {
                @mkdir($ytDir, 0755, true);
            }
            $tempPath = $ytDir . DIRECTORY_SEPARATOR . 'yt_' . uniqid() . '.mp4';
        } else {
            $tempPath = tempnam(sys_get_temp_dir(), 'social_import_');
        }

        if ($isYouTube) {
            if (!Auth::user()->can_import_youtube) {
                @unlink($tempPath);
                return ['success' => false, 'message' => 'YouTube import is not enabled for your account.'];
            }
            $downloadResult = $this->youtubeService->downloadVideo($mediaId, $tempPath);
            if (!$downloadResult['success']) {
                @unlink($tempPath);
                $msg = $downloadResult['error'] ?? "Direct video download is not supported by YouTube's official API. You can manually upload the file to your library.";
                return ['success' => false, 'message' => $msg];
            }
        } else {
            if (!$remoteUrl) {
                @unlink($tempPath);
                $msg = "No direct download URL found.";
                if ($account->provider === 'tiktok') {
                    $msg = "Direct video download is not supported by TikTok's official API. You can manually upload the file to your library.";
                }
                return ['success' => false, 'message' => $msg];
            }

            try {
                $response = Http::withOptions(['sink' => $tempPath, 'timeout' => 300])->get($remoteUrl);
                if (!$response->successful()) {
                    @unlink($tempPath);
                    return ['success' => false, 'message' => 'Failed to download media file: ' . $response->status()];
                }
            } catch (Exception $e) {
                @unlink($tempPath);
                return ['success' => false, 'message' => 'Download exception: ' . $e->getMessage()];
            }
        }

        $fileSize = filesize($tempPath);
        if ($fileSize === 0) {
            @unlink($tempPath);
            return ['success' => false, 'message' => 'Downloaded file is empty.'];
        }

        return ['success' => true, 'tempPath' => $tempPath];
    }

    private function processAndSaveImportedMedia($account, string $mediaId, array $mediaData, string $tempPath): Media
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $tempPath);
        finfo_close($finfo);

        $fileSize = filesize($tempPath);

        $extension = (($mediaData['media_type'] ?? '') === 'VIDEO' || str_contains($mimeType, 'video')) ? 'mp4' : 'jpg';
        $filename = 'imported_' . $mediaId . '_' . Str::random(5) . '.' . $extension;
        $path = "media/" . Auth::id() . "/" . $filename;

        Storage::disk('public')->put($path, fopen($tempPath, 'r'));
        @unlink($tempPath);

        $remoteThumbUrl = $mediaData['thumbnail_url'] ?? null;
        $thumbnailPath = null;
        if ($remoteThumbUrl) {
            try {
                $thumbContents = @file_get_contents($remoteThumbUrl);
                if ($thumbContents) {
                    $thumbFilename = 'thumb_imp_' . $mediaId . '_' . Str::random(5) . '.jpg';
                    $thumbnailPath = 'thumbnails/' . $thumbFilename;
                    Storage::disk('public')->put($thumbnailPath, $thumbContents);
                }
            } catch (Exception $e) {
                Log::warning("Media Import: Failed to download thumbnail for {$mediaId}: " . $e->getMessage());
            }
        }

        $media = Media::create([
            'user_id' => Auth::id(),
            'filename' => !empty($mediaData['caption']) ? Str::limit($mediaData['caption'], 50) . '.' . $extension : $filename,
            'path' => $path,
            'url' => Storage::url($path),
            'mime_type' => $mimeType ?? ((($mediaData['media_type'] ?? '') === 'VIDEO') ? 'video/mp4' : 'image/jpeg'),
            'type' => (str_contains($mimeType ?? '', 'video') || ($mediaData['media_type'] ?? '') === 'VIDEO') ? 'video' : 'image',
            'size' => $fileSize ?? 0,
            'thumbnail_path' => $thumbnailPath,
            'duration' => $mediaData['duration'] ?? null,
            'watermark_text' => Auth::user()->watermark_enabled ? Auth::user()->watermark_text : null,
        ]);

        ProcessMedia::dispatch($media);

        return $media;
    }

    public function getItemHtml(Media $media)
    {
        if ($media->user_id != Auth::id()) {
            abort(403);
        }

        // Return the HTML for the single item
        return view('media.partials.item', compact('media'))->render();
    }
}
