<?php

namespace App\Http\Controllers\Api\V1;

use App\Jobs\LiveStreamJob;
use App\Http\Controllers\Api\V1\Concerns\ProvidesLiveCapabilities;
use App\Http\Controllers\Controller;
use App\Http\Resources\SocialAccountResource;
use App\Models\Comment;
use App\Models\LiveBroadcast;
use App\Models\Media;
use App\Models\SocialAccount;
use App\Services\Live\Actions\CreateBroadcastAction;
use App\Services\Live\Actions\EndBroadcastAction;
use App\Services\Live\Actions\FetchLiveChatAction;
use App\Services\Live\Actions\SendLiveChatAction;
use App\Services\Live\Actions\StartPlaylistStreamAction;
use App\Services\Live\BroadcastHistoryService;
use App\Services\Live\WhipProxyService;
use App\Services\Social\FacebookService;
use App\Support\Observability\ObservabilityContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LiveController extends Controller
{
    use ProvidesLiveCapabilities;

    public function __construct(
        private readonly CreateBroadcastAction $createBroadcastAction,
        private readonly StartPlaylistStreamAction $startPlaylistStreamAction,
        private readonly EndBroadcastAction $endBroadcastAction,
        private readonly FetchLiveChatAction $fetchLiveChatAction,
        private readonly SendLiveChatAction $sendLiveChatAction,
        private readonly BroadcastHistoryService $broadcastHistoryService,
        private readonly FacebookService $facebookService,
        private readonly WhipProxyService $whipProxyService
    ) {
    }

    /**
     * Get user's broadcast history
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $perPage = max(1, min(100, (int) $request->integer('per_page', 20)));
        $accountIds = $user->allAccessibleSocialAccounts()->pluck('id');

        $history = LiveBroadcast::query()
            ->with(['socialAccount:id,name,provider,avatar'])
            ->whereIn('social_account_id', $accountIds)
            ->orderByDesc('started_at')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $history->items(),
            'meta' => [
                'current_page' => $history->currentPage(),
                'last_page' => $history->lastPage(),
                'per_page' => $history->perPage(),
                'total' => $history->total(),
            ],
        ]);
    }

    /**
     * Report live provider capabilities/readiness globally or for a specific account.
     */
    public function capabilities(Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'nullable|exists:social_accounts,id',
        ]);

        $account = null;
        if (!empty($validated['account_id'])) {
            $account = SocialAccount::findOrFail($validated['account_id']);
            $this->authorize('view', $account);
        }

        $providers = $account ? [$account->provider] : ['youtube', 'facebook', 'instagram', 'tiktok'];
        $caps = [];

        foreach ($providers as $provider) {
            $caps[$provider] = $this->providerCapability($provider, $account);
        }

        return response()->json([
            'success' => true,
            'account_id' => $account?->id,
            'provider' => $account?->provider,
            'data' => $caps,
        ]);
    }

    /**
     * Store manual TikTok RTMP credentials on a connected TikTok account.
     */
    public function saveTikTokRtmp(Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'required|exists:social_accounts,id',
            'live_server_url' => ['required', 'string', 'max:2048', 'regex:/^rtmps?:\/\//i'],
            'live_stream_key' => 'required|string|max:512',
            'live_share_url' => 'nullable|string|max:2048',
        ]);

        $account = SocialAccount::findOrFail($validated['account_id']);

        if ($account->provider !== 'tiktok') {
            return response()->json([
                'success' => false,
                'error' => 'This endpoint only supports TikTok accounts.',
            ], 422);
        }

        $this->authorize('update', $account);

        $serverUrl = rtrim((string) $validated['live_server_url'], '/');
        $streamKey = ltrim((string) $validated['live_stream_key'], '/');
        $streamUrl = $serverUrl . '/' . $streamKey;

        $metadata = is_array($account->metadata) ? $account->metadata : [];
        $metadata['live_server_url'] = $serverUrl;
        $metadata['live_stream_key'] = $streamKey;
        $metadata['live_stream_url'] = $streamUrl;

        if (array_key_exists('live_share_url', $validated)) {
            $metadata['live_share_url'] = $validated['live_share_url'] ?: null;
        }

        $account->metadata = $metadata;
        $account->save();

        return response()->json([
            'success' => true,
            'message' => 'TikTok RTMP credentials saved.',
            'account' => new SocialAccountResource($account),
            'data' => [
                'account_id' => $account->id,
                'live_server_url' => $metadata['live_server_url'],
                'live_share_url' => $metadata['live_share_url'] ?? null,
                'has_stream_key' => !empty($metadata['live_stream_key']),
                'masked_stream_key' => $this->maskStreamKey((string) $metadata['live_stream_key']),
            ],
        ]);
    }

    /**
     * Create a new live broadcast (Webcam mode)
     */
    public function createBroadcast(Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'required|exists:social_accounts,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'should_loop' => 'boolean',
            'publish_mode' => 'nullable|in:external_encoder,browser_whip',
        ]);

        $account = SocialAccount::findOrFail($validated['account_id']);

        $this->authorize('view', $account);

        try {
            $result = $this->createBroadcastAction->handle($account, $validated);
            $publishMode = (string) ($validated['publish_mode'] ?? 'external_encoder');

            if ($publishMode === 'browser_whip' && !$this->whipProxyService->isEnabled()) {
                try {
                    $this->endBroadcastAction->handle($account, (string) ($result['broadcast_id'] ?? ''));
                } catch (\Throwable $cleanupException) {
                    Log::warning('WHIP not configured cleanup failed after live create', [
                        'account_id' => $account->id,
                        'broadcast_id' => $result['broadcast_id'] ?? null,
                        'error' => $cleanupException->getMessage(),
                        'trace_id' => ObservabilityContext::resolveTraceId(),
                    ]);
                }

                return response()->json([
                    'success' => false,
                    'error' => 'Browser webcam publishing (WHIP) is not configured on this server.',
                ], 501);
            }

            $history = $this->broadcastHistoryService->create(
                auth()->id(),
                $account,
                $validated,
                $result,
                'webcam',
                null,
                [
                    'publish_mode' => $publishMode,
                ]
            );

            $payload = [
                'success' => true,
                'server_url' => $result['server_url'],
                'stream_key' => $result['stream_key'],
                'broadcast_id' => $result['broadcast_id'],
                'live_chat_id' => $result['live_chat_id'] ?? null,
                'history_id' => $history->id,
                'publish_mode' => $publishMode,
            ];

            if ($publishMode === 'browser_whip') {
                $payload['whip'] = [
                    'session_endpoint' => '/api/v1/live/whip/session',
                    'ice_servers' => config('live.webcam.whip.ice_servers', []),
                ];
                $payload['message'] = 'Broadcast created. Browser webcam publishing is ready.';
            } else {
                $payload['message'] = 'Broadcast created successfully. Use these credentials in OBS or your streaming software.';
            }

            return response()->json([
                ...$payload,
            ]);
        } catch (\Exception $e) {
            Log::error('Live broadcast creation failed', [
                'account_id' => $account->id,
                'provider' => $account->provider,
                'error' => $e->getMessage(),
                'trace_id' => ObservabilityContext::resolveTraceId(),
            ]);

            $status = in_array($e->getCode(), [403, 501], true) ? $e->getCode() : 500;
            return response()->json([
                'success' => false,
                'error' => 'Failed to create broadcast: ' . $e->getMessage()
            ], $status);
        }
    }

    /**
     * Create a WHIP session for browser webcam publishing.
     */
    public function createWhipSession(Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'required|exists:social_accounts,id',
            'broadcast_id' => 'required|string',
            'offer_sdp' => 'required|string',
        ]);

        $account = SocialAccount::findOrFail($validated['account_id']);
        $this->authorize('view', $account);

        try {
            $liveRecord = LiveBroadcast::query()
                ->where('social_account_id', $account->id)
                ->where('broadcast_id', $validated['broadcast_id'])
                ->whereIn('status', ['live', 'starting'])
                ->latest('started_at')
                ->first();

            if (!$liveRecord) {
                return response()->json([
                    'success' => false,
                    'error' => 'Active broadcast not found for this account.',
                ], 404);
            }

            $rtmpUrl = $this->buildRtmpUrlFromHistory($liveRecord);
            $session = $this->whipProxyService->createSession((string) $validated['offer_sdp'], [
                'rtmp_url' => $rtmpUrl,
                'broadcast_id' => (string) $validated['broadcast_id'],
                'provider' => (string) $account->provider,
            ]);

            $meta = is_array($liveRecord->meta) ? $liveRecord->meta : [];
            $meta['publish_mode'] = $meta['publish_mode'] ?? 'browser_whip';
            $meta['whip_resource_url'] = $session['resource_url'] ?? null;
            $meta['whip_connected_at'] = now()->toIso8601String();
            $liveRecord->meta = $meta;
            $liveRecord->save();

            return response()->json([
                'success' => true,
                'answer_sdp' => $session['answer_sdp'],
                'resource_url' => $session['resource_url'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::error('WHIP session create failed', [
                'account_id' => $account->id,
                'broadcast_id' => $validated['broadcast_id'],
                'error' => $e->getMessage(),
                'trace_id' => ObservabilityContext::resolveTraceId(),
            ]);

            $status = in_array((int) $e->getCode(), [400, 401, 403, 404, 409, 422, 500, 501, 502], true)
                ? (int) $e->getCode()
                : 500;

            return response()->json([
                'success' => false,
                'error' => 'Failed to create WHIP session: ' . $e->getMessage(),
            ], $status);
        }
    }

    /**
     * Close a WHIP session.
     */
    public function endWhipSession(Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'required|exists:social_accounts,id',
            'resource_url' => 'nullable|string',
        ]);

        $account = SocialAccount::findOrFail($validated['account_id']);
        $this->authorize('view', $account);

        try {
            $this->whipProxyService->deleteSession($validated['resource_url'] ?? null);

            if (!empty($validated['resource_url'])) {
                $activeRows = LiveBroadcast::query()
                    ->where('social_account_id', $account->id)
                    ->whereIn('status', ['live', 'starting'])
                    ->get();

                foreach ($activeRows as $row) {
                    $meta = is_array($row->meta) ? $row->meta : [];
                    if (($meta['whip_resource_url'] ?? null) !== $validated['resource_url']) {
                        continue;
                    }

                    unset($meta['whip_resource_url']);
                    $meta['whip_disconnected_at'] = now()->toIso8601String();
                    $row->meta = $meta;
                    $row->save();
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'WHIP session closed.',
            ]);
        } catch (\Throwable $e) {
            Log::warning('WHIP session close failed', [
                'account_id' => $account->id,
                'error' => $e->getMessage(),
                'trace_id' => ObservabilityContext::resolveTraceId(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Failed to close WHIP session: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Stream from media library (Library mode)
     */
    public function streamPlaylist(Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'required|exists:social_accounts,id',
            'mirror_account_ids' => 'nullable|array',
            'mirror_account_ids.*' => 'integer|exists:social_accounts,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'should_loop' => 'boolean',
            'media_ids' => 'required|array|min:1',
            'media_ids.*' => 'exists:media,id'
        ]);

        $account = SocialAccount::findOrFail($validated['account_id']);

        $this->authorize('view', $account);

        $mirrorAccountIds = collect($validated['mirror_account_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0 && $id !== (int) $account->id)
            ->unique()
            ->values();

        $mirrorAccounts = SocialAccount::query()
            ->whereIn('id', $mirrorAccountIds)
            ->get()
            ->values();

        foreach ($mirrorAccounts as $mirrorAccount) {
            $this->authorize('view', $mirrorAccount);
        }

        $destinationAccounts = collect([$account])
            ->merge($mirrorAccounts)
            ->unique('id')
            ->values();

        // Get media files
        $mediaFiles = Media::whereIn('id', $validated['media_ids'])
            ->where('user_id', auth()->id())
            ->where('type', 'video')
            ->get();

        if ($mediaFiles->count() !== count($validated['media_ids'])) {
            return response()->json([
                'success' => false,
                'error' => 'Some media files were not found or you do not have access to them.'
            ], 404);
        }

        try {
            if ($destinationAccounts->count() > 1) {
                $result = $this->startMulticastPlaylistStream($destinationAccounts, $mediaFiles, $validated);

                return response()->json([
                    'success' => true,
                    'details' => $result['primary'],
                    'destinations' => $result['destinations'],
                    'destinations_count' => count($result['destinations']),
                    'history_ids' => $result['history_ids'],
                    'message' => 'Multi-destination playlist stream started successfully!',
                ]);
            }

            $result = $this->startPlaylistStreamAction->handle($account, $mediaFiles, $validated);
            $history = $this->broadcastHistoryService->create(
                auth()->id(),
                $account,
                $validated,
                $result,
                'playlist',
                $validated['media_ids']
            );

            return response()->json([
                'success' => true,
                'details' => $result,
                'history_id' => $history->id,
                'message' => 'Playlist stream started successfully!'
            ]);
        } catch (\Exception $e) {
            Log::error('Playlist stream failed', [
                'account_id' => $account->id,
                'provider' => $account->provider,
                'media_count' => $mediaFiles->count(),
                'error' => $e->getMessage(),
                'trace_id' => ObservabilityContext::resolveTraceId(),
            ]);

            $status = in_array($e->getCode(), [403, 501], true) ? $e->getCode() : 500;
            return response()->json([
                'success' => false,
                'error' => 'Failed to start stream: ' . $e->getMessage()
            ], $status);
        }
    }

    /**
     * End an active broadcast
     */
    public function endBroadcast(Request $request)
    {
        $validated = $request->validate([
            'broadcast_id' => 'required|string',
            'account_id' => 'required|exists:social_accounts,id',
            'duration' => 'nullable|integer'
        ]);

        $account = SocialAccount::findOrFail($validated['account_id']);

        $this->authorize('view', $account);

        try {
            $liveRecord = LiveBroadcast::query()
                ->where('social_account_id', $account->id)
                ->where('broadcast_id', $validated['broadcast_id'])
                ->latest('started_at')
                ->first();

            $whipResourceUrl = data_get($liveRecord?->meta, 'whip_resource_url');
            if (!empty($whipResourceUrl)) {
                try {
                    $this->whipProxyService->deleteSession((string) $whipResourceUrl);
                } catch (\Throwable $whipException) {
                    Log::warning('WHIP session cleanup failed during stream end', [
                        'social_account_id' => $account->id,
                        'broadcast_id' => $validated['broadcast_id'],
                        'resource_url' => $whipResourceUrl,
                        'error' => $whipException->getMessage(),
                        'trace_id' => ObservabilityContext::resolveTraceId(),
                    ]);
                }

                if ($liveRecord !== null) {
                    $meta = is_array($liveRecord->meta) ? $liveRecord->meta : [];
                    unset($meta['whip_resource_url']);
                    $meta['whip_disconnected_at'] = now()->toIso8601String();
                    $liveRecord->meta = $meta;
                    $liveRecord->save();
                }
            }

            $multicastGroupId = data_get($liveRecord?->meta, 'multicast_group_id');

            if (!empty($multicastGroupId)) {
                $groupRecords = LiveBroadcast::query()
                    ->where('meta->multicast_group_id', $multicastGroupId)
                    ->whereIn('status', ['live', 'starting'])
                    ->orderBy('id')
                    ->get();

                if ($groupRecords->isEmpty() && $liveRecord !== null) {
                    $groupRecords = collect([$liveRecord]);
                }

                $accountIds = $groupRecords->pluck('social_account_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
                $this->killLiveStreamProcess($accountIds, $multicastGroupId);

                $endedCount = 0;
                foreach ($groupRecords as $record) {
                    $targetAccount = SocialAccount::find($record->social_account_id);
                    if (!$targetAccount) {
                        continue;
                    }

                    try {
                        $this->endBroadcastAction->handle($targetAccount, (string) $record->broadcast_id);
                    } catch (\Throwable $endException) {
                        Log::warning('Failed ending one multicast destination', [
                            'group_id' => $multicastGroupId,
                            'broadcast_id' => $record->broadcast_id,
                            'social_account_id' => $record->social_account_id,
                            'error' => $endException->getMessage(),
                            'trace_id' => ObservabilityContext::resolveTraceId(),
                        ]);
                    }

                    $this->broadcastHistoryService->markEnded(
                        socialAccountId: (int) $record->social_account_id,
                        broadcastId: (string) $record->broadcast_id,
                        duration: $validated['duration'] ?? null
                    );
                    $endedCount++;
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Multicast broadcast ended successfully.',
                    'ended_count' => $endedCount,
                ]);
            }

            $this->killLiveStreamProcess([(int) $account->id], null);
            $this->endBroadcastAction->handle($account, $validated['broadcast_id']);
            $this->broadcastHistoryService->markEnded(
                socialAccountId: $account->id,
                broadcastId: $validated['broadcast_id'],
                duration: $validated['duration'] ?? null
            );

            return response()->json([
                'success' => true,
                'message' => 'Broadcast ended successfully.'
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to end broadcast', [
                'broadcast_id' => $validated['broadcast_id'],
                'provider' => $account->provider,
                'error' => $e->getMessage(),
                'trace_id' => ObservabilityContext::resolveTraceId(),
            ]);

            $status = in_array($e->getCode(), [403, 501], true) ? $e->getCode() : 500;
            return response()->json([
                'success' => false,
                'error' => 'Failed to end broadcast: ' . $e->getMessage()
            ], $status);
        }
    }

    private function startMulticastPlaylistStream($destinationAccounts, $mediaFiles, array $validated): array
    {
        $created = [];
        $groupId = (string) Str::uuid();

        try {
            foreach ($destinationAccounts as $destinationAccount) {
                $destinationResult = $this->createBroadcastAction->handle($destinationAccount, $validated);
                $rtmpUrl = (string) ($destinationResult['rtmp_url'] ?? '');
                if ($rtmpUrl === '') {
                    throw new \RuntimeException('Provider did not return RTMP URL for account ' . $destinationAccount->id);
                }

                $created[] = [
                    'account' => $destinationAccount,
                    'result' => $destinationResult,
                    'rtmp_url' => $rtmpUrl,
                ];
            }
        } catch (\Throwable $createException) {
            foreach ($created as $item) {
                try {
                    $this->endBroadcastAction->handle($item['account'], (string) ($item['result']['broadcast_id'] ?? ''));
                } catch (\Throwable $cleanupException) {
                    Log::warning('Failed cleanup after multicast setup failure', [
                        'social_account_id' => $item['account']->id,
                        'broadcast_id' => $item['result']['broadcast_id'] ?? null,
                        'error' => $cleanupException->getMessage(),
                        'trace_id' => ObservabilityContext::resolveTraceId(),
                    ]);
                }
            }

            throw $createException;
        }

        $accountIds = array_map(
            static fn ($item) => (int) $item['account']->id,
            $created
        );
        $rtmpUrls = array_map(
            static fn ($item) => $item['rtmp_url'],
            $created
        );

        LiveStreamJob::dispatch(
            $mediaFiles,
            $rtmpUrls,
            (bool) ($validated['should_loop'] ?? true),
            (int) $created[0]['account']->id,
            $accountIds,
            $groupId
        );

        $historyIds = [];
        $destinations = [];
        foreach ($created as $item) {
            $account = $item['account'];
            $result = $item['result'];

            $history = $this->broadcastHistoryService->create(
                auth()->id(),
                $account,
                $validated,
                $result,
                'playlist',
                $validated['media_ids'],
                [
                    'multicast_group_id' => $groupId,
                    'multicast_primary_account_id' => (int) $created[0]['account']->id,
                    'multicast_accounts' => $accountIds,
                ]
            );

            $historyIds[] = $history->id;
            $destinations[] = [
                'account_id' => (int) $account->id,
                'provider' => $account->provider,
                'name' => $account->name,
                'broadcast_id' => $result['broadcast_id'] ?? null,
                'share_url' => $result['share_url'] ?? null,
                'history_id' => $history->id,
                'is_primary' => (int) $account->id === (int) $created[0]['account']->id,
            ];
        }

        return [
            'group_id' => $groupId,
            'primary' => $created[0]['result'],
            'destinations' => $destinations,
            'history_ids' => $historyIds,
        ];
    }

    private function killLiveStreamProcess(array $accountIds, ?string $groupId): void
    {
        $pidFilePaths = [];
        if (!empty($groupId)) {
            $pidFilePaths[] = storage_path("app/live_streams/group_{$groupId}.pid");
        }
        foreach (array_unique(array_map('intval', $accountIds)) as $accountId) {
            if ($accountId <= 0) {
                continue;
            }
            $pidFilePaths[] = storage_path("app/live_streams/account_{$accountId}.pid");
        }

        $pids = [];
        foreach ($pidFilePaths as $pidFilePath) {
            if (!file_exists($pidFilePath)) {
                continue;
            }
            $pidValue = trim((string) file_get_contents($pidFilePath));
            if ($pidValue !== '' && ctype_digit($pidValue)) {
                $pids[] = (int) $pidValue;
            }
            @unlink($pidFilePath);
        }

        foreach (array_unique($pids) as $pid) {
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                exec("taskkill /F /PID " . escapeshellarg((string) $pid) . " 2>nul");
            } else {
                exec("kill -9 " . escapeshellarg((string) $pid) . " > /dev/null 2>&1");
            }
            Log::info('Killed LiveStreamJob FFmpeg process', [
                'pid' => $pid,
                'group_id' => $groupId,
                'account_ids' => $accountIds,
                'trace_id' => ObservabilityContext::resolveTraceId(),
            ]);
        }
    }

    private function buildRtmpUrlFromHistory(LiveBroadcast $record): string
    {
        $serverUrl = trim((string) ($record->server_url ?? ''));
        $streamKey = trim((string) ($record->stream_key ?? ''));
        if ($serverUrl === '' || $streamKey === '') {
            throw new \RuntimeException('Broadcast RTMP credentials are missing in history.', 422);
        }

        return rtrim($serverUrl, '/') . '/' . ltrim($streamKey, '/');
    }

    /**
     * Get live chat messages (YouTube only)
     */
    public function getChat(Request $request)
    {
        $validated = $request->validate([
            'live_chat_id' => 'nullable|string',
            'broadcast_id' => 'nullable|string',
            'account_id' => 'required|exists:social_accounts,id',
            'page_token' => 'nullable|string'
        ]);

        $account = SocialAccount::findOrFail($validated['account_id']);

        $this->authorize('view', $account);

        try {
            if ($account->provider === 'youtube') {
                if (empty($validated['live_chat_id'])) {
                    return response()->json([
                        'success' => false,
                        'error' => 'live_chat_id is required for YouTube chat.',
                    ], 422);
                }

                $chatData = $this->fetchLiveChatAction->handle($account, $validated['live_chat_id'], $validated['page_token'] ?? null);

                return response()->json([
                    'success' => true,
                    'messages' => $chatData['messages'],
                    'nextPageToken' => $chatData['nextPageToken'] ?? null
                ]);
            }

            if ($account->provider === 'facebook') {
                $chatData = $this->fetchFacebookLiveComments(
                    $account,
                    $validated['broadcast_id'] ?? null,
                    $validated['page_token'] ?? null
                );

                return response()->json([
                    'success' => true,
                    'messages' => $chatData['messages'],
                    'nextPageToken' => $chatData['nextPageToken'] ?? null
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Live chat is only available for YouTube and Facebook broadcasts.',
            ], 400);
        } catch (\Exception $e) {
            Log::error('Failed to fetch live chat', [
                'live_chat_id' => $validated['live_chat_id'] ?? null,
                'broadcast_id' => $validated['broadcast_id'] ?? null,
                'error' => $e->getMessage()
            ]);

            $status = in_array($e->getCode(), [400, 501], true) ? $e->getCode() : 500;
            return response()->json([
                'success' => false,
                'error' => 'Failed to fetch chat: ' . $e->getMessage()
            ], $status);
        }
    }

    private function fetchFacebookLiveComments(SocialAccount $account, ?string $broadcastId, ?string $pageToken): array
    {
        $cursor = is_numeric($pageToken) ? (int) $pageToken : 0;
        $liveRecord = null;
        if ($broadcastId !== null && $broadcastId !== '') {
            $liveRecord = LiveBroadcast::query()
                ->where('social_account_id', $account->id)
                ->where('broadcast_id', $broadcastId)
                ->latest('started_at')
                ->first();
        }

        $baseQuery = Comment::query()
            ->where('social_account_id', $account->id)
            ->where('platform', 'facebook')
            ->orderBy('id');

        // Prefer stream window filtering when broadcast exists to avoid missing comments
        // caused by inconsistent Facebook external_post_id formats.
        if ($liveRecord?->started_at) {
            $baseQuery->where('created_at', '>=', $liveRecord->started_at->copy()->subMinutes(2));
        }

        $query = clone $baseQuery;
        $hasBroadcastFilter = false;

        // Use strict post-id matching only when we don't have a broadcast window.
        if (!$liveRecord?->started_at && $broadcastId !== null && $broadcastId !== '') {
            $pagePostId = $account->provider_account_id . '_' . $broadcastId;
            $rawId = str_contains($broadcastId, '_')
                ? (string) substr($broadcastId, strrpos($broadcastId, '_') + 1)
                : $broadcastId;

            $query->where(function ($q) use ($broadcastId, $pagePostId, $rawId) {
                $q->where('external_post_id', $broadcastId)
                    ->orWhere('external_post_id', $pagePostId)
                    ->orWhere('external_post_id', $rawId);
            });
            $hasBroadcastFilter = true;
        }

        if ($cursor > 0) {
            $query->where('id', '>', $cursor);
        }

        $rows = $query->limit(100)->get();

        // Fallback: some FB webhooks store post IDs in a form that may not match the broadcast ID.
        // If strict filtering returns nothing on first page, fall back to stream-window comments.
        if ($rows->isEmpty() && $hasBroadcastFilter && $cursor === 0) {
            $fallback = clone $baseQuery;
            $rows = $fallback->limit(100)->get();
        }

        // Defensive fallback: if stream-window filtering still yields nothing (time skew / old broadcast row),
        // return recent Facebook comments for this account so live panel remains useful.
        if ($rows->isEmpty() && $cursor === 0) {
            $rows = Comment::query()
                ->where('social_account_id', $account->id)
                ->where('platform', 'facebook')
                ->where('created_at', '>=', now()->subHours(6))
                ->orderBy('id')
                ->limit(100)
                ->get();
        }

        $messages = $rows->map(function (Comment $comment) {
            return [
                'id' => (string) $comment->id,
                'comment_id' => $comment->id,
                'platform' => 'facebook',
                'external_post_id' => $comment->external_post_id,
                'is_reply_by_me' => (bool) $comment->is_reply_by_me,
                'snippet' => [
                    'displayMessage' => (string) ($comment->content ?? ''),
                    'publishedAt' => optional($comment->published_at)->toIso8601String()
                        ?? optional($comment->created_at)->toIso8601String(),
                ],
                'authorDetails' => [
                    'displayName' => (string) ($comment->author_name ?? 'Unknown User'),
                    'profileImageUrl' => $comment->author_avatar,
                    'channelId' => (string) ($comment->external_id ?? $comment->id),
                ],
            ];
        })->values()->all();

        $nextPageToken = $rows->isNotEmpty() ? (string) $rows->last()->id : $pageToken;

        return [
            'messages' => $messages,
            'nextPageToken' => $nextPageToken,
        ];
    }

    /**
     * Send a chat message (YouTube only)
     */
    public function sendChat(Request $request)
    {
        $validated = $request->validate([
            'live_chat_id' => 'required|string',
            'account_id' => 'required|exists:social_accounts,id',
            'message' => 'required|string|max:200'
        ]);

        $account = SocialAccount::findOrFail($validated['account_id']);

        $this->authorize('view', $account);

        try {
            $this->sendLiveChatAction->handle($account, $validated['live_chat_id'], $validated['message']);

            return response()->json([
                'success' => true,
                'message' => 'Chat message sent successfully.'
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send chat message', [
                'live_chat_id' => $validated['live_chat_id'],
                'error' => $e->getMessage()
            ]);

            $status = in_array($e->getCode(), [400, 501], true) ? $e->getCode() : 500;
            return response()->json([
                'success' => false,
                'error' => 'Failed to send message: ' . $e->getMessage()
            ], $status);
        }
    }

}
