<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\Concerns\RespondsWithThirdPartyErrors;
use App\Http\Controllers\Controller;
use App\Http\Resources\MediaResource;
use App\Services\Media\Actions\ReformatVideoAction;
use App\Services\Media\Actions\ExtractVideoFramesAction;
use App\Services\Media\Actions\ApplyWatermarkAction;
use App\Services\Media\Actions\ImportSocialMediaAction;
use App\Services\Media\Actions\ListSocialImportMediaAction;
use App\Http\Requests\Media\ListMediaRequest;
use App\Http\Requests\Media\MediaStatusRequest;
use App\Http\Requests\Media\UpdateMediaRequest;
use App\Models\Media;
use App\Models\SocialAccount;
use App\Jobs\ProcessMedia;
use App\Jobs\LiveStreamJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use App\Services\Social\FacebookService;
use App\Services\Social\YouTubeService;
use App\Services\Social\TikTokService;
use Pion\Laravel\ChunkUpload\Receiver\FileReceiver;
use App\Services\Media\Actions\ListMediaAction;
use App\Services\Media\Actions\GetMediaStatusAction;
use App\Services\Media\Actions\UpdateMediaAction;
use App\Services\Media\Actions\DeleteMediaAction;

class MediaController extends Controller
{
    use RespondsWithThirdPartyErrors;

    protected $facebookService;
    protected $youtubeService;
    protected $tiktokService;
    protected $listMediaAction;
    protected $getMediaStatusAction;
    protected $updateMediaAction;
    protected $deleteMediaAction;
    protected $reformatVideoAction;
    protected $extractVideoFramesAction;
    protected $applyWatermarkAction;
    protected $importSocialMediaAction;
    protected $listSocialImportMediaAction;

    public function __construct(
        FacebookService $facebookService,
        YouTubeService $youtubeService,
        TikTokService $tiktokService,
        ListMediaAction $listMediaAction,
        GetMediaStatusAction $getMediaStatusAction,
        UpdateMediaAction $updateMediaAction,
        DeleteMediaAction $deleteMediaAction,
        ReformatVideoAction $reformatVideoAction,
        ExtractVideoFramesAction $extractVideoFramesAction,
        ApplyWatermarkAction $applyWatermarkAction,
        ImportSocialMediaAction $importSocialMediaAction,
        ListSocialImportMediaAction $listSocialImportMediaAction
    ) {
        $this->facebookService = $facebookService;
        $this->youtubeService = $youtubeService;
        $this->tiktokService = $tiktokService;
        $this->listMediaAction = $listMediaAction;
        $this->getMediaStatusAction = $getMediaStatusAction;
        $this->updateMediaAction = $updateMediaAction;
        $this->deleteMediaAction = $deleteMediaAction;
        $this->reformatVideoAction = $reformatVideoAction;
        $this->extractVideoFramesAction = $extractVideoFramesAction;
        $this->applyWatermarkAction = $applyWatermarkAction;
        $this->importSocialMediaAction = $importSocialMediaAction;
        $this->listSocialImportMediaAction = $listSocialImportMediaAction;
    }
    /**
     * List media items for the user.
     */
    public function index(ListMediaRequest $request)
    {
        $media = $this->listMediaAction->handle(
            Auth::user(),
            $request->input('type'),
            (int) $request->get('limit', 24)
        );

        return response()->json([
            'success' => true,
            'data' => MediaResource::collection($media->getCollection()),
            'meta' => [
                'current_page' => $media->currentPage(),
                'last_page' => $media->lastPage(),
                'total' => $media->total(),
            ]
        ]);
    }

    /**
     * Chunk Upload implementation using Pion Receiver.
     */
    public function upload(Request $request, FileReceiver $receiver)
    {
        // Check Storage Limit
        if (!auth()->user()->canUseFeature('media_storage_mb')) {
            return response()->json(['error' => 'Storage limit reached. Please upgrade your plan.'], 403);
        }

        // 1. Handle Chunked Upload
        if ($receiver->isUploaded()) {
            $save = $receiver->receive();
            if ($save->isFinished()) {
                // All chunks received, save the complete file
                return $this->saveFile($save->getFile());
            }

            // Chunk received but not finished
            $handler = $save->handler();
            return response()->json([
                'done' => $handler->getPercentageDone(),
                'status' => true
            ]);
        }

        // 2. Fallback for standard multipart/form-data upload (non-chunked)
        if ($request->hasFile('file')) {
            return $this->saveFile($request->file('file'));
        }

        return response()->json(['error' => 'Upload failed or file missing'], 422);
    }

    /**
     * Standard Store (for small files/testing).
     */
    public function store(Request $request)
    {
        // Check Storage Limit
        if (!auth()->user()->canUseFeature('media_storage_mb')) {
            return response()->json(['error' => 'Storage limit reached. Please upgrade your plan.'], 403);
        }

        $request->validate([
            'file' => 'required|file|max:1048576' // 1GB limit for chunked/standard
        ]);

        return $this->saveFile($request->file('file'));
    }

    /**
     * Poll processing status.
     */
    public function status(MediaStatusRequest $request)
    {
        $status = $this->getMediaStatusAction->handle(Auth::user(), $request->input('ids', []));
        return response()->json($status);
    }

    public function update(UpdateMediaRequest $request, Media $media)
    {
        $this->authorize('update', $media);

        try {
            $updatedMedia = $this->updateMediaAction->handle(Auth::user(), $media, $request->validated());

            Log::error("Media Update Request Data: " . json_encode($request->all()));
            Log::error("Media Update Result: Success - New Filename: " . $updatedMedia->filename);

            return response()->json([
                'success' => true,
                'message' => 'Media updated',
                'media' => new MediaResource($updatedMedia)
            ]);
        } catch (\Exception $e) {
            Log::error("Media Update Failed: " . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Server Error: ' . $e->getMessage()], 500);
        }
    }

    public function destroy(Media $media)
    {
        $this->authorize('delete', $media);

        $result = $this->deleteMediaAction->handle(Auth::user(), $media);
        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
        ], $result['status']);
    }

    protected function saveFile(\Illuminate\Http\UploadedFile $file)
    {
        $allowedMimes = [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
            'video/mp4',
            'video/quicktime',
            'video/x-msvideo',
            'video/webm'
        ];

        if (!in_array($file->getMimeType(), $allowedMimes)) {
            return response()->json(['error' => 'File type not supported. Allowed: JPG, PNG, GIF, WEBP, MP4, MOV, AVI, WEBM'], 422);
        }

        $path = $file->store("media/" . Auth::id(), "public");

        $media = Media::create([
            'user_id' => Auth::id(),
            'filename' => $file->getClientOriginalName(),
            'path' => $path,
            'url' => Storage::url($path),
            'mime_type' => $file->getMimeType(),
            'type' => str_contains($file->getMimeType(), 'video') ? 'video' : 'image',
            'size' => $file->getSize(),
        ]);

        ProcessMedia::dispatch($media);

        return response()->json([
            'success' => true,
            'data' => new MediaResource($media)
        ]);
    }
    /**
     * List media from a social account (for import)
     */
    public function socialMediaList(Request $request)
    {
        $request->validate([
            'account_id' => 'required|integer|exists:social_accounts,id',
            'limit' => 'nullable|integer|min:1|max:90',
        ]);

        $result = $this->listSocialImportMediaAction->handle(
            Auth::user(),
            (int) $request->account_id,
            (int) $request->input('limit', 90)
        );
        if (($result['success'] ?? false) === true) {
            return response()->json($result['body'], (int) ($result['status'] ?? 200));
        }

        if (isset($result['body']) && is_array($result['body'])) {
            return response()->json($result['body'], (int) ($result['status'] ?? 400));
        }

        return $this->thirdPartyErrorResponse(
            $result['error'] ?? 'Provider error',
            (string) ($result['provider'] ?? 'unknown'),
            $result['error_code'] ?? 'THIRD_PARTY_API_FAILED',
            (int) ($result['status'] ?? 502),
            (bool) ($result['retryable'] ?? (($result['error_code'] ?? null) !== 'THIRD_PARTY_UNSUPPORTED'))
        );
    }    /**
     * Import media from Social Platforms (Official API)
     */
    public function importFromSocial(Request $request)
    {
        $request->validate([
            'account_id' => 'required|integer|exists:social_accounts,id',
            'media_id' => 'required|string',
        ]);

        try {
            $result = $this->importSocialMediaAction->handle(
                Auth::user(),
                (int) $request->account_id,
                (string) $request->media_id
            );

            if (($result['success'] ?? false) === true || isset($result['body'])) {
                return response()->json($result['body'] ?? [], (int) ($result['status'] ?? 200));
            }

            return $this->thirdPartyErrorResponse(
                $result['error'] ?? 'Provider error',
                (string) ($result['provider'] ?? 'unknown'),
                (string) ($result['error_code'] ?? 'THIRD_PARTY_API_FAILED'),
                (int) ($result['status'] ?? 502),
                (bool) ($result['retryable'] ?? (($result['error_code'] ?? null) !== 'THIRD_PARTY_UNSUPPORTED'))
            );

        } catch (\Exception $e) {
            Log::error('Import Exception: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Server Error: ' . $e->getMessage()], 500);
        }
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

        $this->authorize('stream', $media);
        if ($media->type !== 'video')
            return response()->json(['error' => 'Only video files can be streamed.'], 422);

        $account = SocialAccount::where('user_id', Auth::id())
            ->where('id', $request->account_id)
            ->firstOrFail();

        try {
            $rtmpUrl = null;
            $startResponse = [];

            if ($account->provider === 'facebook') {
                $res = $this->facebookService->createLiveVideo($account, $request->title, $request->description);
                if (!$res['success'])
                    throw new \Exception($res['error']);
                $rtmpUrl = $res['data']['stream_url'];
                $startResponse = $res['data'];
            } elseif (($account->provider === 'youtube' || $account->provider === 'google')) {
                $res = $this->youtubeService->createLiveBroadcast($account, $request->title, $request->description ?? '');
                if (!$res['success'])
                    throw new \Exception($res['error']);
                $rtmpUrl = $res['data']['stream_url'];
                $startResponse = $res['data'];
            } else {
                return $this->thirdPartyErrorResponse(
                    'Provider not supported for Live Streaming',
                    (string) $account->provider,
                    'THIRD_PARTY_UNSUPPORTED',
                    400,
                    false
                );
            }

            if (!$rtmpUrl)
                throw new \Exception("Failed to retrieve RTMP URL.");

            // Dispatch FFmpeg Job
            LiveStreamJob::dispatch($media, $rtmpUrl, $request->boolean('should_loop', false));

            return response()->json([
                'success' => true,
                'message' => 'Live Stream Started! It may take a minute to appear online.',
                'details' => $startResponse
            ]);

        } catch (\Exception $e) {
            Log::error("Stream Init Failed: " . $e->getMessage());
            return $this->thirdPartyErrorResponse(
                $e->getMessage(),
                (string) $account->provider,
                'THIRD_PARTY_API_FAILED',
                502,
                true
            );
        }
    }

    public function reformat(Request $request, Media $media)
    {
        $this->authorize('reformat', $media);

        $request->validate([
            'target_ratio' => 'required|string|in:9:16,16:9,1:1',
            'method' => 'required|string|in:pad,crop'
        ]);

        try {
            $path = $this->reformatVideoAction->execute(
                $media,
                $request->target_ratio,
                $request->input('method', 'pad')
            );

            /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
            $disk = Storage::disk($media->disk ?? config('filesystems.default'));
            return response()->json([
                'success' => true,
                'path' => $path,
                'url' => $disk->url($path)
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function extractFrames(Request $request, Media $media)
    {
        $this->authorize('extractFrames', $media);

        try {
            $frames = $this->extractVideoFramesAction->execute($media, $request->input('count', 5));
            return response()->json(['success' => true, 'frames' => $frames]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function applyWatermark(Request $request, Media $media)
    {
        $this->authorize('applyWatermark', $media);

        try {
            $path = $this->applyWatermarkAction->execute($media, auth()->user());
            /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
            $disk = Storage::disk($media->disk ?? config('filesystems.default'));
            return response()->json([
                'success' => true,
                'path' => $path,
                'url' => $disk->url($path)
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

}
