<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SocialAccounts\GetSocialPagesRequest;
use App\Http\Requests\SocialAccounts\InitSocialAuthRequest;
use App\Http\Requests\SocialAccounts\StoreSocialPagesRequest;
use App\Http\Requests\SocialAccounts\UpdateSocialAccountRequest;
use App\Models\SocialAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Services\Social\Actions\DeleteSocialAccountAction;
use App\Services\Social\Actions\GetSocialPagesAction;
use App\Services\Social\Actions\InitSocialAuthAction;
use App\Services\Social\Actions\ListSocialAccountsAction;
use App\Services\Social\Actions\RefreshSocialAccountAction;
use App\Services\Social\Actions\StoreSocialPagesAction;
use App\Services\Social\Actions\ToggleSocialAccountAction;
use App\Services\Social\Actions\UpdateSocialAccountAction;
use App\Services\Social\Actions\HandleSocialCallbackAction;
use App\Services\Social\TikTokService;
use App\Services\Social\YouTubeService;
use App\Services\Social\FacebookService;
use App\Traits\SanitizesUtf8;
use Exception;

class SocialAccountController extends Controller
{
    use SanitizesUtf8;
    protected $tiktokService;
    protected $youtubeService;
    protected $facebookService;
    protected $listSocialAccountsAction;
    protected $updateSocialAccountAction;
    protected $toggleSocialAccountAction;
    protected $deleteSocialAccountAction;
    protected $refreshSocialAccountAction;
    protected $initSocialAuthAction;
    protected $getSocialPagesAction;
    protected $storeSocialPagesAction;
    protected $connectSocialAccountAction;
    protected $handleSocialCallbackAction;

    public function __construct(
        TikTokService $tiktokService,
        YouTubeService $youtubeService,
        FacebookService $facebookService,
        ListSocialAccountsAction $listSocialAccountsAction,
        UpdateSocialAccountAction $updateSocialAccountAction,
        ToggleSocialAccountAction $toggleSocialAccountAction,
        DeleteSocialAccountAction $deleteSocialAccountAction,
        RefreshSocialAccountAction $refreshSocialAccountAction,
        InitSocialAuthAction $initSocialAuthAction,
        GetSocialPagesAction $getSocialPagesAction,
        StoreSocialPagesAction $storeSocialPagesAction,
        \App\Services\Social\Actions\ConnectSocialAccountAction $connectSocialAccountAction,
        HandleSocialCallbackAction $handleSocialCallbackAction
    ) {
        $this->tiktokService = $tiktokService;
        $this->youtubeService = $youtubeService;
        $this->facebookService = $facebookService;
        $this->listSocialAccountsAction = $listSocialAccountsAction;
        $this->updateSocialAccountAction = $updateSocialAccountAction;
        $this->toggleSocialAccountAction = $toggleSocialAccountAction;
        $this->deleteSocialAccountAction = $deleteSocialAccountAction;
        $this->refreshSocialAccountAction = $refreshSocialAccountAction;
        $this->initSocialAuthAction = $initSocialAuthAction;
        $this->getSocialPagesAction = $getSocialPagesAction;
        $this->storeSocialPagesAction = $storeSocialPagesAction;
        $this->connectSocialAccountAction = $connectSocialAccountAction;
        $this->handleSocialCallbackAction = $handleSocialCallbackAction;
    }

    /**
     * Display a listing of connected social accounts.
     */
    public function index()
    {
        $user = Auth::user();
        $data = $this->listSocialAccountsAction->handle($user);

        return response()->json([
            'success' => true,
            'accounts' => $data['accounts'],
            'provider_config' => $data['provider_config'],
            'limits' => $data['limits'],
        ]);
    }


    /**
     * Initialize OAuth flow.
     */
    public function initAuth(InitSocialAuthRequest $request)
    {
        $authUrl = $this->initSocialAuthAction->handle($request->provider, Auth::id());

        return response()->json([
            'auth_url' => $authUrl,
        ]);
    }

    /**
     * Handle OAuth Callback.
     */
    public function handleCallback(Request $request, $provider)
    {
        try {
            $result = $this->handleSocialCallbackAction->handle($provider, $request->input('state'));
            return redirect($result['redirect']);
        } catch (Exception $e) {
            Log::error('Social Callback Error: ' . $e->getMessage());
            return redirect(config('app.frontend_url', config('app.url')) . "/social-accounts?status=error&message=" . urlencode($e->getMessage()));
        }
    }

    /**
     * Get pages from temp cache for selection.
     */
    public function getPages(GetSocialPagesRequest $request)
    {
        $result = $this->getSocialPagesAction->handle($request->key, Auth::id());
        return response()->json($result['payload'], $result['status']);
    }

    /**
     * Store selected pages.
     */
    public function storePages(StoreSocialPagesRequest $request)
    {
        $result = $this->storeSocialPagesAction->handle($request->key, $request->pages, Auth::user());
        return response()->json($result['payload'], $result['status']);
    }

    // ... (Keep existing refresh, update, destroy, getCreatorInfo methods below) ...

    public function update(UpdateSocialAccountRequest $request, SocialAccount $socialAccount)
    {
        $this->authorize('update', $socialAccount);

        $this->updateSocialAccountAction->handle($socialAccount, $request->name);

        return response()->json(['success' => true, 'message' => 'Account name updated']);
    }

    public function destroy(SocialAccount $socialAccount)
    {
        $this->authorize('delete', $socialAccount);

        $result = $this->deleteSocialAccountAction->handle(Auth::user(), $socialAccount);
        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
        ], $result['status']);
    }

    public function refresh(SocialAccount $socialAccount)
    {
        $this->authorize('refresh', $socialAccount);
        $result = $this->refreshSocialAccountAction->handle($socialAccount);
        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
            'stats' => $result['stats'] ?? null,
            'error_code' => $result['error_code'] ?? null,
            'provider' => $result['provider'] ?? null,
            'retryable' => $result['retryable'] ?? null,
        ], $result['status'] ?? 200);
    }

    public function toggle(SocialAccount $socialAccount)
    {
        $this->authorize('toggle', $socialAccount);

        $isActive = $this->toggleSocialAccountAction->handle($socialAccount);

        return response()->json([
            'success' => true,
            'message' => 'Account status updated',
            'is_active' => $isActive
        ]);
    }

    public function getCreatorInfo(SocialAccount $socialAccount)
    {
        $this->authorize('view', $socialAccount);
        // ... (Use previous implementation)
        if ($socialAccount->provider !== 'tiktok')
            return response()->json(['error' => 'Not supported'], 400);
        return response()->json($this->sanitizeDataUtf8($this->tiktokService->getCreatorInfo($socialAccount)));
    }
}
