<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Post;

class PostController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('view_posts');

        $query = Post::with(['user:id,name,email', 'media']);

        if ($request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                // Search by post content or user name/email
                $q->where('content', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQ) use ($search) {
                        $userQ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        $posts = $query->orderBy('created_at', 'desc')->paginate($request->itemsPerPage ?? 10);

        // Map posts to inject parsed stats
        $posts->getCollection()->transform(function ($post) {
            $stats = ['likes' => 0, 'comments' => 0, 'shares' => 0];

            if ($post->results && is_array($post->results)) {
                foreach ($post->results as $platform => $accounts) {
                    if (is_array($accounts)) {
                        foreach ($accounts as $accountId => $data) {
                            if (isset($data['stats']) && is_array($data['stats'])) {
                                $stats['likes'] += (int) ($data['stats']['like_count'] ?? 0);
                                $stats['comments'] += (int) ($data['stats']['comment_count'] ?? 0);
                                $stats['shares'] += (int) ($data['stats']['share_count'] ?? 0);
                            }
                        }
                    }
                }
            }

            $post->aggregated_stats = $stats;
            return $post;
        });

        return response()->json([
            'success' => true,
            'data' => $posts
        ]);
    }
}
