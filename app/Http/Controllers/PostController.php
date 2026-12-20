<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Post;
use App\Models\Media;
use App\Services\FacebookService;
use App\Services\TikTokService;
use App\Services\YouTubeService;
use App\Services\SmartSchedulingService;
use App\Services\PostManagementService;

class PostController extends Controller
{
    protected $tikTokService;
    protected $youTubeService;
    protected $facebookService;
    protected $postManagementService;
    protected $smartSchedulingService;

    public function __construct(
        TikTokService $tikTokService, 
        YouTubeService $youTubeService, 
        FacebookService $facebookService,
        PostManagementService $postManagementService,
        SmartSchedulingService $smartSchedulingService
    ) {
        $this->tikTokService = $tikTokService;
        $this->youTubeService = $youTubeService;
        $this->facebookService = $facebookService;
        $this->postManagementService = $postManagementService;
        $this->smartSchedulingService = $smartSchedulingService;
    }

    // public function index(Request $request)
    // {
    //     $query = Auth::user()->posts()->latest();

    //     if ($request->has('platform') && $request->platform != 'all') {
    //         $platform = $request->platform;
    //         $query->whereJsonContains('platforms', $platform);
    //     }

    //     $posts = $query->paginate(10);
    //     $accounts = Auth::user()->socialAccounts->keyBy('provider');
    //     return view('posts.index', compact('posts', 'accounts'));
    // }

    public function index(Request $request)
    {
        $user = Auth::user();
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();
        
        // Show posts owned by the user OR posts made to accounts the user has access to
        $query = Post::where(function($q) use ($user, $accessibleAccountIds) {
            $q->where('user_id', $user->id);
            
            if (!empty($accessibleAccountIds)) {
                // Check if any of the post's platform_accounts overlap with the user's accessible accounts
                // Use JSON_OVERLAPS or similar depending on DB, but for JSON arrays:
                foreach ($accessibleAccountIds as $id) {
                    $q->orWhereJsonContains('platform_accounts', (int)$id)
                      ->orWhereJsonContains('platform_accounts', (string)$id);
                }
            }
        })->latest();

        if ($request->has('platform') && $request->platform !== 'all') {
            $platform = $request->platform;
            $query->whereJsonContains('platforms', $platform);
        }

        $posts = $query->paginate(10);
        
        // --- IMPROVED ACCOUNT LOOKUP ---
        // 1. Start with currently accessible accounts
        $accounts = $user->allAccessibleSocialAccounts()->keyBy('id'); 
        
        // 2. Also include any accounts that are referenced in the posts we're showing
        // (This prevents "Unknown Account" for posts owned by the user but using shared accounts)
        $extraAccountIds = [];
        foreach ($posts as $p) {
            if (is_array($p->platform_accounts)) {
                foreach ($p->platform_accounts as $accId) {
                    if (!$accounts->has($accId)) {
                        $extraAccountIds[] = $accId;
                    }
                }
            }
        }
        
        if (!empty($extraAccountIds)) {
            $extraAccounts = \App\Models\SocialAccount::whereIn('id', array_unique($extraAccountIds))->get();
            foreach ($extraAccounts as $acc) {
                $accounts->put($acc->id, $acc);
            }
        }
        // --------------------------------
        
        return view('posts.index', compact('posts', 'accounts'));
    }
    public function create(Request $request)
    {
        $accounts = Auth::user()->allAccessibleSocialAccounts()->filter(fn($account) => $account->is_active)->values();
        
        $preselectedMedia = [];
        if ($request->has('media')) {
            $mediaIds = explode(',', $request->media);
            // Ensure user owns the media
            $preselectedMedia = Auth::user()->media()->whereIn('id', $mediaIds)->get();
        }

        return view('posts.create', compact('accounts', 'preselectedMedia'));
    }

    public function store(Request $request)
    {
        // \Log::info('PostController::store called', $request->all());
        
        $request->validate([
            'platform_accounts' => 'required|array|min:1', // Changed from platforms
            'platform_accounts.*' => 'exists:social_accounts,id',
            'title' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'hashtags' => 'nullable|string',
            'scheduled_at' => 'nullable|date|after:now',
            'media' => 'nullable|array',
            'media.*' => 'exists:media,id',
        ]);
        
        $userTimezone = session('app_timezone', 'UTC'); 

            $scheduledAtUTC = null;
            if ($request->scheduled_at) {
                try {
                    // STEP A: Interpret the input as USER'S local time
                    $date = \Carbon\Carbon::parse($request->scheduled_at, $userTimezone);
                    
                    // STEP B: Convert it to UTC for the database
                    $date->setTimezone('UTC');
                    $scheduledAtUTC = $date;
                } catch (\Exception $e) {
                    $scheduledAtUTC = now(); // Fallback
                }
            }
        // unresolved platform_accounts to models and check access
    $accessibleAccountIds = Auth::user()->allAccessibleSocialAccounts()->pluck('id')->toArray();
    foreach ($request->platform_accounts as $accountId) {
        if (!in_array($accountId, $accessibleAccountIds)) {
            return back()->withErrors(['platform_accounts' => 'One or more selected accounts are not accessible.'])->withInput();
        }
    }

    $uniqueProviders = [];
    $selectedAccounts = \App\Models\SocialAccount::whereIn('id', $request->platform_accounts)->get();
        foreach ($selectedAccounts as $acc) {
            $uniqueProviders[] = $acc->provider;
        }
        $platforms = array_unique($uniqueProviders);

        // TikTok Audit Compliance Check (Requirement #b)
        if (in_array('tiktok', $platforms)) {
            foreach ($selectedAccounts as $acc) {
                if ($acc->provider === 'tiktok') {
                    $creatorInfo = $this->tikTokService->getCreatorInfo($acc);
                    if ($creatorInfo['success'] && isset($creatorInfo['data']['can_post']) && !$creatorInfo['data']['can_post']) {
                        return back()->withErrors([
                            'platform_accounts' => 'TikTok account (@' . ($acc->name ?? 'Unknown') . '): ' . ($creatorInfo['data']['error_message'] ?? 'Unable to post at this moment. Please try again later.')
                        ])->withInput();
                    }

                    // Video Duration Compliance (Requirement #c)
                    if ($creatorInfo['success'] && !empty($request->media)) {
                        $maxDuration = $creatorInfo['data']['max_video_post_duration_sec'] ?? 0;
                        if ($maxDuration > 0) {
                            $mediaItems = \App\Models\Media::whereIn('id', $request->media)->where('type', 'video')->get();
                            foreach ($mediaItems as $video) {
                                if ($video->duration > $maxDuration) {
                                    return back()->withErrors([
                                        'media' => "Video '{$video->filename}' is too long for TikTok. Maximum allowed is {$maxDuration} seconds."
                                    ])->withInput();
                                }
                            }
                        }
                    }
                }
            }
        }

        // Inject into request for compatibility if needed, or use local var
        $request->merge(['platforms' => $platforms]); 

        $versions = $request->versions ?? [];
        $commonTitle = $request->title;
        $commonContent = $request->content;
        $hashtags = $request->hashtags ? ' ' . $request->hashtags : '';

        // Platform specific validation and defaults
        if (in_array('youtube', $request->platforms)) {
            // If no specific title provided, use common title
            if (empty($versions['youtube']['title'])) {
                if (!$commonTitle) {
                    \Log::warning('PostController: YouTube title validation failed');
                    return back()->withErrors(['title' => 'Title is required for YouTube.'])->withInput();
                }
                $versions['youtube']['title'] = $commonTitle;
            }
            // If no specific description, use common content + hashtags
            if (empty($versions['youtube']['description'])) {
                $versions['youtube']['description'] = $commonContent . $hashtags;
            }
            
            // Set defaults for visibility if not present (though HTML select has default)
            if (empty($versions['youtube']['visibility'])) {
                $versions['youtube']['visibility'] = 'public';
            }
        }
        
        if (in_array('twitter', $request->platforms)) {
             if (empty($versions['twitter']['content'])) {
                 $versions['twitter']['content'] = substr($commonContent . $hashtags, 0, 280);
             }
        }

        // For other platforms (Facebook, Instagram, LinkedIn), ensure they have content
        foreach ($request->platforms as $platform) {
            if (!in_array($platform, ['youtube', 'twitter'])) {
                if (empty($versions[$platform]['content'])) {
                    $versions[$platform]['content'] = $commonContent . $hashtags;
                }
            }
        }



        if (empty($commonTitle) && !empty($versions)) {
            foreach ($platforms as $plat) { // Use local $platforms
                if (!empty($versions[$plat]['title'])) {
                    $commonTitle = $versions[$plat]['title'];
                    break;
                }
            }
        }

        // Audit Fallback: Treat TikTok caption as title/content if empty
        if (empty($commonTitle) && isset($versions['tiktok']['content'])) {
            $commonTitle = $versions['tiktok']['content'];
        }
        if (empty($commonContent) && isset($versions['tiktok']['content'])) {
            $commonContent = $versions['tiktok']['content'];
        }

        $post = Auth::user()->posts()->create([
            'status' => $request->scheduled_at ? 'scheduled' : 'processing', // Processing for immediate
            'scheduled_at' => $scheduledAtUTC,
            'platforms' => $platforms, 
            'platform_accounts' => $request->platform_accounts, // Save specific accounts
            'title' => $commonTitle,
            'content' => $commonContent,
            'hashtags' => $request->hashtags,
            'versions' => $versions,
        ]);

        if ($request->has('media')) {
            $post->media()->attach($request->media);
        }

        // Handle Publishing
        if (!$request->scheduled_at) {
            \Log::info("PostController: Dispatching individual jobs for Post {$post->id}");
            
            $accounts = \App\Models\SocialAccount::whereIn('id', $request->platform_accounts)->get();
            foreach ($accounts as $account) {
                \App\Jobs\PublishPostJob::dispatch($post, $account);
            }
            
            // Point 5d: TikTok UX Compliance - Notify about processing time
            $message = 'Post is being published in the background.';
            if (in_array('tiktok', $platforms)) {
                $message .= ' Note: It may take a few minutes for your TikTok content to process and be visible on your profile.';
            }
            
            return redirect()->route('posts.index')->with('success', $message);
        }

        return redirect()->route('posts.index')->with('success', 'Post scheduled successfully.');
    }
    public function edit(Post $post)
    {
        $user = Auth::user();
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();
        
        // Allow editing if user owns the post OR has access to ANY of the platforms the post is for
        $hasAccountAccess = false;
        if (!empty($post->platform_accounts)) {
            foreach ($post->platform_accounts as $accId) {
                if (in_array($accId, $accessibleAccountIds)) {
                    $hasAccountAccess = true;
                    break;
                }
            }
        }

        if ($post->user_id != $user->id && !$hasAccountAccess) {
            abort(403, 'You do not have permission to edit this post.');
        }
        $accounts = $user->allAccessibleSocialAccounts();
        $postMedia = $post->media()->pluck('media.id')->toArray();
        
        $postContent = is_array($post->content) ? ($post->content['content'] ?? '') : (is_string($post->content) ? $post->content : '');
        $postHashtags = $post->hashtags ?? (is_array($post->content) ? ($post->content['hashtags'] ?? '') : '');

        return view('posts.edit', compact('post', 'accounts', 'postMedia', 'postContent', 'postHashtags'));
    }

    public function update(Request $request, Post $post)
    {
        $user = Auth::user();
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        // Allow update if user owns the post OR has access to ANY of the platforms the post is for
        $hasAccountAccess = false;
        if (!empty($post->platform_accounts)) {
            foreach ($post->platform_accounts as $accId) {
                if (in_array($accId, $accessibleAccountIds)) {
                    $hasAccountAccess = true;
                    break;
                }
            }
        }

        if ($post->user_id != $user->id && !$hasAccountAccess) {
            abort(403, 'You do not have permission to update this post.');
        }

        $request->validate([
            'platform_accounts' => 'required|array|min:1',
            'title' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'hashtags' => 'nullable|string',
            'scheduled_at' => 'nullable|date|after:now',
            'media' => 'nullable|array',
            'media.*' => 'exists:media,id',
        ]);

        $userTimezone = session('app_timezone', 'UTC');
        $scheduledAtUTC = null;
        if ($request->scheduled_at) {
            try {
                $date = \Carbon\Carbon::parse($request->scheduled_at, $userTimezone);
                $date->setTimezone('UTC');
                $scheduledAtUTC = $date;
            } catch (\Exception $e) {
                $scheduledAtUTC = now();
            }
        }

        // Derive platforms from accounts
        $uniqueProviders = [];
        $selectedAccounts = \App\Models\SocialAccount::whereIn('id', $request->platform_accounts)->get();
        foreach ($selectedAccounts as $acc) {
            $uniqueProviders[] = $acc->provider;
        }
        $platforms = array_unique($uniqueProviders);

        // TikTok Audit Compliance Check (Requirement #b)
        if (in_array('tiktok', $platforms)) {
            foreach ($selectedAccounts as $acc) {
                if ($acc->provider === 'tiktok') {
                    $creatorInfo = $this->tikTokService->getCreatorInfo($acc);
                    if ($creatorInfo['success'] && isset($creatorInfo['data']['can_post']) && !$creatorInfo['data']['can_post']) {
                        return back()->withErrors([
                            'platform_accounts' => 'TikTok account (@' . ($acc->name ?? 'Unknown') . '): ' . ($creatorInfo['data']['error_message'] ?? 'Unable to post at this moment. Please try again later.')
                        ])->withInput();
                    }

                    // Video Duration Compliance (Requirement #c)
                    if ($creatorInfo['success'] && !empty($request->media)) {
                        $maxDuration = $creatorInfo['data']['max_video_post_duration_sec'] ?? 0;
                        if ($maxDuration > 0) {
                            $mediaItems = \App\Models\Media::whereIn('id', $request->media)->where('type', 'video')->get();
                            foreach ($mediaItems as $video) {
                                if ($video->duration > $maxDuration) {
                                    return back()->withErrors([
                                        'media' => "Video '{$video->filename}' is too long for TikTok. Maximum allowed is {$maxDuration} seconds."
                                    ])->withInput();
                                }
                            }
                        }
                    }
                }
            }
        }

        $versions = $request->versions ?? [];
        $commonTitle = $request->title;
        $commonContent = $request->content;

        // Ensure title/content logic matches store if versions are empty
        // (Simplified update matching store logic)
        
        $post->update([
            'status' => $request->scheduled_at ? 'scheduled' : 'processing',
            'scheduled_at' => $scheduledAtUTC,
            'platforms' => array_values($platforms),
            'platform_accounts' => $request->platform_accounts,
            'title' => $commonTitle,
            'content' => $commonContent,
            'hashtags' => $request->hashtags,
            'versions' => $versions,
        ]);

        if ($request->has('media')) {
            $post->media()->sync($request->media);
        }

        // Handle Immediate Publishing
        if (!$request->scheduled_at) {
            \Log::info("PostController@update: Dispatching individual jobs for Post {$post->id}");
            
            $accounts = \App\Models\SocialAccount::whereIn('id', $request->platform_accounts)->get();
            foreach ($accounts as $account) {
                \App\Jobs\PublishPostJob::dispatch($post, $account);
            }
            
            return redirect()->route('posts.index')->with('success', 'Post is being updated and published. Check status shortly.');
        }

        return redirect()->route('posts.index')->with('success', 'Post updated successfully.');
    }
// --- FIX 1: Robust Single Delete ---
    public function destroy(Post $post)
    {
        $user = Auth::user();
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $hasAccountAccess = false;
        if (!empty($post->platform_accounts)) {
            foreach ($post->platform_accounts as $accId) {
                if (in_array($accId, $accessibleAccountIds)) {
                    $hasAccountAccess = true;
                    break;
                }
            }
        }

        if ($post->user_id != $user->id && !$hasAccountAccess) {
            abort(403, 'You do not have permission to delete this post.');
        }

        $messages = [];
        try {
            // Attempt to remove from Facebook/YouTube/TikTok
            // We wrap this in try-catch so API errors don't stop local deletion
            $messages = $this->postManagementService->cleanupRemotePosts($post);
        } catch (\Exception $e) {
            Log::error("Single Destroy: Remote cleanup failed for Post {$post->id}: " . $e->getMessage());
        }

        // FORCE DELETE LOCAL RECORD (This runs even if API fails)
        $post->delete();
        
        $msg = 'Post deleted successfully.';
        if (!empty($messages)) {
            $msg .= ' ' . implode(' ', array_unique($messages));
        }

        return redirect()->route('posts.index')->with('success', $msg);
    }

    // --- FIX 2: Robust Bulk Delete ---
    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:posts,id',
        ]);

        $count = 0;
        $allMessages = [];

        foreach ($request->ids as $id) {
            $post = Post::find($id);
            // Ensure post exists and belongs to user
            if ($post && $post->user_id === Auth::id()) {
                
                try {
                    // Try to delete from Social Platforms
                    $msgs = $this->postManagementService->cleanupRemotePosts($post);
                    if (!empty($msgs)) {
                        $allMessages = array_merge($allMessages, $msgs);
                    }
                } catch (\Exception $e) {
                    // Log error but CONTINUE to delete the local post
                    Log::error("Bulk Destroy: Remote cleanup failed for Post {$id}: " . $e->getMessage());
                }

                // FORCE DELETE LOCAL RECORD
                $post->delete();
                $count++;
            }
        }

        $msg = "{$count} posts deleted successfully.";
        if (!empty($allMessages)) {
            $uniqueMsgs = array_unique($allMessages);
            if (count($uniqueMsgs) > 3) {
                 $msg .= ' Remote posts were also removed from connected platforms.';
            } else {
                 $msg .= ' ' . implode(' ', $uniqueMsgs);
            }
        }

        return redirect()->route('posts.index')->with('success', $msg);
    }
    public function retry(Post $post)
    {
        \Log::info("Retry request received for Post ID: {$post->id}");
        
        if ($post->user_id != Auth::id()) {
            abort(403);
        }

        $this->postManagementService->retryPost($post);

        return back()->with('success', 'Post retry queued.');
    }

    public function refreshStats(Post $post)
    {
        $success = $this->postManagementService->refreshPostStats($post);
        
        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => $success,
                'results' => $post->results,
                'message' => $success ? 'Stats updated successfully.' : 'No new stats available or platform not supported.'
            ]);
        }

        if ($success) {
            return back()->with('success', 'Stats updated successfully.');
        }
        return back()->with('info', 'No new stats available or platform not supported for stats.');
    }
    public function status(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:posts,id'
        ]);

        $posts = Post::whereIn('id', $request->ids)->get();
        // Load relationships needed for view
        $posts->load('media', 'user'); 
        
        $accounts = Auth::user()->socialAccounts->groupBy('provider')->map(function ($group) {
            return $group->first();
        });

        $data = $posts->map(function ($post) use ($accounts) {
            return [
                'id' => $post->id,
                'status' => $post->status,
                'status_html' => view('posts.partials.status_column', [
                    'post' => $post, 
                    'accounts' => $accounts
                ])->render(),
                'results' => $post->results,
                'has_results' => !empty($post->results),
            ];
        });

        return response()->json(['posts' => $data]);
    }
    /**
     * Remove a single account destination from a post.
     */
    public function destroyAccount(Post $post, $accountId)
    {
        // 1. Authorization
        if (!Auth::user()->hasAccessToAccount($accountId)) {
            abort(403, 'You do not have permission to modify this account association.');
        }

        // 2. Identify Provider & Account
        $account = \App\Models\SocialAccount::find($accountId);
        if (!$account) return back()->with('error', 'Account not found.');
        
        $provider = $account->provider;
        $results = $post->results ?? [];
        $remoteId = null;

        // 3. Find Remote ID
        if (isset($results[$provider])) {
            if (isset($results[$provider][$accountId]['id'])) {
                 $remoteId = $results[$provider][$accountId]['id'];
            } elseif (isset($results[$provider][$accountId]['publish_id'])) {
                 $remoteId = $results[$provider][$accountId]['publish_id'];
            } elseif (isset($results[$provider]['id'])) {
                 $remoteId = $results[$provider]['id'];
            }
        }

        // 4. Remote Cleanup
        if ($remoteId) {
            try {
                if ($provider === 'youtube') {
                    $this->youTubeService->deletePost($account, $remoteId);
                } elseif (in_array($provider, ['facebook', 'instagram', 'linkedin'])) {
                    $this->facebookService->deletePost($account, $remoteId);
                } elseif ($provider === 'tiktok') {
                    $this->tikTokService->deletePost($account, $remoteId);
                }
                \Log::info("Post Destruction: Successfully removed post {$post->id} from {$provider} (Remote ID: {$remoteId})");
            } catch (\Exception $e) {
                \Log::warning("Remote deletion failed for Post {$post->id} Account {$accountId}: " . $e->getMessage());
            }
        }

        // 5. Update Local Data
        $platformAccounts = $post->platform_accounts ?? [];
        
        // Use loose check for account search
        $key = array_search($accountId, $platformAccounts);
        if ($key === false) {
            // Try again with casting to string/int
            foreach ($platformAccounts as $k => $id) {
                if ((string)$id === (string)$accountId) {
                    $key = $k;
                    break;
                }
            }
        }
        
        if ($key !== false) {
            unset($platformAccounts[$key]);
            $post->platform_accounts = array_values($platformAccounts);
        }

        // Update Results
        if (isset($results[$provider])) {
            if (isset($results[$provider][$accountId])) {
                unset($results[$provider][$accountId]);
            } elseif (count($results[$provider]) === 1 || isset($results[$provider]['id'])) {
                unset($results[$provider]);
            }
            $post->results = $results;
        }

        // 6. Handle Final Deletion
        if (empty($post->platform_accounts)) {
            $post->delete();
            return redirect()->route('posts.index')->with('success', 'Post deleted completely.');
        }

        $post->save();
        return back()->with('success', 'Destination removed successfully.');
    }

    public function getSmartSchedule(Request $request)
    {
        $request->validate([
            'accounts' => 'required|array',
            'accounts.*' => 'string'
        ]);

        $result = $this->smartSchedulingService->getBestPostingTime($request->accounts);

        return response()->json($result);
    }
}
