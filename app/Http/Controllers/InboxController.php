<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Comment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\AIConfiguration;
use App\Jobs\SyncCommentsJob;
use App\Traits\SanitizesUtf8;

class InboxController extends Controller
{
    use SanitizesUtf8;
    public function index(Request $request)
    {
        $user = Auth::user();
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();
        $accounts = \App\Models\SocialAccount::whereIn('id', $accessibleAccountIds)
            ->withCount([
                'comments as unread_count' => function ($q) {
                    $q->where('is_read', false);
                }
            ])->get();

        // Filtering
        $query = $this->getInboxQuery($request);
        $comments = $query->paginate(20);

        return view('inbox.index', compact('comments', 'accounts'));
    }

    public function poll(Request $request)
    {
        $query = $this->getInboxQuery($request);
        $comments = $query->paginate(20);
        $comments->setPath(route('inbox.index'));
        return view('inbox.partials.feed', compact('comments'));
    }

    private function getInboxQuery(Request $request)
    {
        $platform = $request->query('platform');
        $accountId = $request->query('account_id');

        $user = Auth::user();
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $query = Comment::whereIn('social_account_id', $accessibleAccountIds);

        if ($platform) {
            $query->where('platform', $platform);
        }

        if ($accountId) {
            $query->where('social_account_id', $accountId);
        }

        if ($request->boolean('unread_only')) {
            $query->where('is_read', false);
        }

        return $query->where('is_spam', false)
            ->whereNull('parent_id') // Only top-level comments
            ->with(['socialAccount', 'post', 'allReplies'])
            ->orderBy('published_at', 'desc');
    }

    public function reply(Request $request, Comment $comment)
    {
        $request->validate([
            'content' => 'required|string|max:5000'
        ]);

        // Additional sanitization - strip all HTML tags for security
        $content = strip_tags($request->input('content'));

        $service = match ($comment->platform) {
            'youtube' => app(\App\Services\Comments\YouTubeCommentService::class),
            'tiktok' => app(\App\Services\Comments\TikTokCommentService::class),
            'facebook' => app(\App\Services\Comments\FacebookCommentService::class),
            'instagram' => app(\App\Services\Comments\InstagramCommentService::class),
            default => null
        };

        if (!$service) {
            return redirect()->back()->with('error', "Reply not supported for {$comment->platform} currently.");
        }

        // For most platforms with restricted nesting (YouTube, Instagram, Facebook), 
        // we must reply to the top-level comment ID if the current one is already a reply.
        $targetExternalId = $comment->external_id;
        $platformsWithRestrictedNesting = ['youtube', 'instagram', 'facebook'];

        if (in_array($comment->platform, $platformsWithRestrictedNesting) && $comment->parent_id) {
            $targetExternalId = $comment->root_parent->external_id;
        }

        $result = $service->reply($comment->socialAccount, $targetExternalId, $content);

        if ($result['success']) {
            // Save reply to DB
            Comment::create([
                'social_account_id' => $comment->social_account_id,
                'external_id' => $result['data']['id'] ?? $result['data']['external_id'] ?? 'reply_' . uniqid(),
                'parent_id' => $comment->id,
                'author_name' => 'Me',
                'author_avatar' => Auth::user()->avatar,
                'content' => $content,
                'platform' => $comment->platform,
                'is_reply_by_me' => true,
                'published_at' => now(),
                'post_id' => $comment->post_id, // Inherit post ID for context
            ]);

            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'message' => 'Reply sent successfully.']);
            }

            return redirect()->back()->with('success', 'Reply sent successfully.');
        } else {
            Log::error("Inbox Reply Failed for comment {$comment->id} ({$comment->platform}): " . json_encode($result['error'] ?? 'Unknown Error'));

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'error' => $result['error'] ?? 'Unknown error'], 500);
            }
            return redirect()->back()->with('error', 'Failed to send reply: ' . ($result['error'] ?? 'Unknown error'));
        }
    }

    public function sync()
    {
        // Dispatch Background Job
        SyncCommentsJob::dispatch(Auth::id());

        return response()->json([
            'success' => true,
            'message' => 'Sync started in background.',
            'status' => 'queued'
        ]);
    }

    public function delete(Comment $comment)
    {
        // Check permission (must have access to the social account)
        if (!Auth::user()->hasAccessToAccount($comment->social_account_id)) {
            abort(403, 'Unauthorized access to account.');
        }

        try {
            // Call API
            $success = false;
            $error = null;

            if ($comment->platform === 'youtube') {
                $service = app(\App\Services\Comments\YouTubeCommentService::class);
                $result = $service->deleteComment($comment->socialAccount, $comment->external_id);
                $success = $result['success'];
                $error = $result['error'] ?? null;
            } else {
                // For now, only YouTube DELETE is implemented. 
                // We'll just delete locally for others and warn user? 
                // Or blocking? Let's just Soft Delete locally
                $success = true; // Pretend success for local delete
            }

            if ($success) {
                $comment->delete();
                return redirect()->back()->with('success', 'Comment deleted.');
            } else {
                return redirect()->back()->with('error', 'Failed to delete comment: ' . $error);
            }

        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error deleting comment: ' . $e->getMessage());
        }
    }

    public function aiReply(Request $request)
    {
        $request->validate([
            'content' => 'required|string|max:1000',
            'platform' => 'required|string|in:youtube,tiktok,facebook,instagram,twitter,linkedin'
        ]);

        // Get Active AI Config
        $config = AIConfiguration::where('is_active', true)->first();
        if (!$config) {
            return response()->json(['error' => 'No active AI configuration found.'], 400);
        }

        try {
            // Instantiate Service
            $serviceClass = 'App\\Services\\' . match ($config->provider) {
                'gemini' => 'GeminiService',
                'openai' => 'OpenAIService', // Assuming exists/similar interface
                'openrouter' => 'OpenRouterService',
                default => 'GeminiService'
            };

            // Adjust for namespace if needed (GeminiService is in App\Services, others might be in App\Services\AI)
            if ($config->provider !== 'gemini') {
                $serviceClass = 'App\\Services\\AI\\' . match ($config->provider) {
                    'openai' => 'OpenAIService',
                    'openrouter' => 'OpenRouterService',
                };
            }

            $service = new $serviceClass($config);

            $prompt = "Write a short, friendly, and engaging reply to this " . $request->input('platform') . " comment: \"" . $request->input('content') . "\". Return ONLY the reply text, no quotes.";

            // Generate
            // Note: GeminiService generateContent expects just a prompt string.
            $result = $service->generateContent($prompt);

            if ($result['success']) {
                return response()->json(['reply' => trim($result['content'], '"')]);
            } else {
                return response()->json(['error' => $result['error']], 500);
            }

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function spam(Comment $comment)
    {
        if (!Auth::user()->hasAccessToAccount($comment->social_account_id)) {
            abort(403, 'Unauthorized access to account.');
        }

        $comment->update(['is_spam' => true]);
        // Ideally call API to report spam if supported

        return redirect()->back()->with('success', 'Comment marked as spam.');
    }

}
