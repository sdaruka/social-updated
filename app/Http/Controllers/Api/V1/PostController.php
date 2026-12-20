<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Post\Actions\CreatePostAction;
use App\Services\Post\Actions\UpdatePostAction;
use App\Services\PostManagementService;
use App\Services\SmartSchedulingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class PostController extends Controller
{
    protected $postManagementService;
    protected $smartSchedulingService;
    protected $createPostAction;
    protected $updatePostAction;

    public function __construct(
        PostManagementService $postManagementService,
        SmartSchedulingService $smartSchedulingService,
        CreatePostAction $createPostAction,
        UpdatePostAction $updatePostAction
    ) {
        $this->postManagementService = $postManagementService;
        $this->smartSchedulingService = $smartSchedulingService;
        $this->createPostAction = $createPostAction;
        $this->updatePostAction = $updatePostAction;
    }

    /**
     * List posts for the user and their accessible accounts.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $query = Post::where(function ($q) use ($user, $accessibleAccountIds) {
            $q->where('user_id', $user->id);
            if (!empty($accessibleAccountIds)) {
                foreach ($accessibleAccountIds as $id) {
                    $q->orWhereJsonContains('platform_accounts', (int) $id)
                        ->orWhereJsonContains('platform_accounts', (string) $id);
                }
            }
        })->latest();

        if ($request->has('platform') && $request->platform !== 'all') {
            $query->whereJsonContains('platforms', $request->platform);
        }

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhere('hashtags', 'like', "%{$search}%");
            });
        }

        $posts = $query->with('media')->paginate($request->get('limit', 10));

        // Gather all referenced accounts for the frontend
        $allAccountIds = [];
        foreach ($posts->items() as $post) {
            if (is_array($post->platform_accounts)) {
                $allAccountIds = array_merge($allAccountIds, $post->platform_accounts);
            }
        }
        $accounts = SocialAccount::whereIn('id', array_unique($allAccountIds))->get()->keyBy('id');

        return response()->json([
            'success' => true,
            'data' => PostResource::collection($posts->getCollection()),
            'accounts' => $accounts,
            'meta' => [
                'current_page' => $posts->currentPage(),
                'last_page' => $posts->lastPage(),
                'total' => $posts->total(),
            ]
        ]);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        $isDraft = $request->status === 'draft';

        $rules = [
            'platform_accounts' => $isDraft ? 'nullable|array' : 'required|array|min:1',
            'platform_accounts.*' => 'exists:social_accounts,id',
            'title' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'hashtags' => 'nullable|string',
            'scheduled_at' => 'nullable|date',
            'media' => 'nullable|array',
            'media.*' => 'exists:media,id',
            'versions' => 'nullable|array',
            'status' => 'nullable|string|in:draft,scheduled,processing',
        ];

        $validated = $request->validate($rules);
        $result = $this->createPostAction->handle(Auth::user(), $validated);

        if (!($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Failed to create post.',
            ], (int) ($result['status'] ?? 500));
        }

        return response()->json([
            'success' => true,
            'message' => (string) $result['message'],
            'post' => new PostResource($result['post']),
        ], (int) ($result['status'] ?? 200));
    }

    /**
     * Get smart schedule time.
     */
    public function smartSchedule(Request $request)
    {
        $request->validate(['accounts' => 'required|array']);
        $result = $this->smartSchedulingService->getBestPostingTime($request->accounts);
        return response()->json($result);
    }

    /**
     * Delete a post.
     */
    public function destroy(Post $post)
    {
        $this->authorize('delete', $post);

        try {
            $this->postManagementService->cleanupRemotePosts($post);
        } catch (\Exception $e) {
            Log::error("API Post Delete Error: " . $e->getMessage());
        }

        $post->delete();

        return response()->json(['success' => true, 'message' => 'Post deleted successfully']);
    }

    /**
     * Update an existing post.
     */
    public function update(Request $request, Post $post)
    {
        $this->authorize('update', $post);

        $isDraft = $request->status === 'draft';

        $rules = [
            'platform_accounts' => $isDraft ? 'nullable|array' : 'required|array|min:1',
            'platform_accounts.*' => 'exists:social_accounts,id',
            'title' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'hashtags' => 'nullable|string',
            'scheduled_at' => 'nullable|date',
            'media' => 'nullable|array',
            'media.*' => 'exists:media,id',
            'versions' => 'nullable|array',
            'status' => 'nullable|string|in:draft,scheduled,processing',
        ];

        $validated = $request->validate($rules);
        $result = $this->updatePostAction->handle(Auth::user(), $post, $validated);

        if (!($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Failed to update post.',
            ], (int) ($result['status'] ?? 500));
        }

        return response()->json([
            'success' => true,
            'message' => (string) $result['message'],
            'post' => new PostResource($result['post']),
        ], (int) ($result['status'] ?? 200));
    }

    /**
     * Retry a failed post.
     */
    public function retry(Request $request, Post $post)
    {
        $user = Auth::user();
        if ($user->cannot('retry', $post)) {
            Log::warning("Retry Forbidden: User {$user->id} (Role: {$user->role}) tried to retry Post {$post->id} (Owner: {$post->user_id}) but access was denied.", [
                'platform_accounts' => $post->platform_accounts,
                'accessible_accounts' => $user->allAccessibleSocialAccounts()->pluck('id')->toArray()
            ]);
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'account_id' => 'nullable|integer|exists:social_accounts,id'
        ]);

        $this->postManagementService->retryPost($post, $request->account_id);

        return response()->json(['success' => true, 'message' => 'Post retry queued.']);
    }

    /**
     * Get specific post details.
     */
    public function show(Post $post)
    {
        $this->authorize('view', $post);

        return response()->json([
            'success' => true,
            'post' => new PostResource($post->load('media'))
        ]);
    }


    /**
     * Fetch events for Calendar.
     */
    public function calendarEvents(Request $request)
    {
        $start = $request->query('start');
        $end = $request->query('end');

        $query = Auth::user()->posts()
            ->select('id', 'title', 'content', 'scheduled_at', 'status', 'platforms')
            ->whereNotNull('scheduled_at');

        if ($start) {
            $query->where('scheduled_at', '>=', $start);
        }
        if ($end) {
            $query->where('scheduled_at', '<=', $end);
        }

        $posts = $query->get();

        $events = $posts->map(function ($post) {
            $color = '#3788d8';
            if ($post->status === 'published') {
                $color = '#10b981'; // Tailwind Green 500
            } elseif ($post->status === 'failed') {
                $color = '#ef4444'; // Tailwind Red 500
            } elseif ($post->status === 'draft') {
                $color = '#6b7280'; // Tailwind Gray 500
            } else {
                $color = '#f59e0b'; // Tailwind Amber 500
            }

            // Platform icons (mapped for frontend)
            $platformIcons = collect($post->platforms)->map(function ($p) {
                return match ($p) {
                    'facebook' => 'mdi-facebook',
                    'instagram' => 'mdi-instagram',
                    'twitter' => 'mdi-twitter',
                    'linkedin' => 'mdi-linkedin',
                    'tiktok' => 'mdi-music-note',
                    'youtube' => 'mdi-youtube',
                    'google' => 'mdi-google',
                    default => 'mdi-share-variant'
                };
            });

            return [
                'id' => $post->id,
                'title' => $post->title ?: mb_strimwidth(strip_tags($post->content), 0, 30, "..."),
                'start' => $post->scheduled_at->toIso8601String(),
                'backgroundColor' => $color,
                'borderColor' => $color,
                'textColor' => ($post->status === 'scheduled') ? '#000000' : '#ffffff',
                'extendedProps' => [
                    'status' => $post->status,
                    'platforms' => $post->platforms,
                    'platformIcons' => $platformIcons,
                    'content_full' => mb_strimwidth(strip_tags($post->content), 0, 100, "...")
                ]
            ];
        });

        return response()->json($events);
    }

    /**
     * Reschedule a post.
     */
    public function reschedule(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:posts,id',
            'start' => 'required|date'
        ]);

        $post = Auth::user()->posts()->findOrFail($request->id);

        if ($post->status === 'published') {
            return response()->json(['success' => false, 'message' => 'Cannot reschedule published posts'], 422);
        }

        $post->scheduled_at = \Carbon\Carbon::parse($request->start);

        if ($post->status === 'draft') {
            $post->status = 'scheduled';
        }

        $post->save();

        return response()->json(['success' => true]);
    }
}
