<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Post;
use App\Models\Media;
use App\Models\SocialAccount;

class SearchController extends Controller
{
    public function globalSearch(Request $request)
    {
        $query = $request->get('q');
        $user = $request->user();

        if (!$query || strlen($query) < 2) {
            return response()->json(['results' => []]);
        }

        // Search Posts
        $posts = Post::where('user_id', $user->id)
            ->where(function($q) use ($query) {
                $q->where('title', 'like', "%{$query}%")
                  ->orWhere('content->default', 'like', "%{$query}%");
            })
            ->limit(5)
            ->get(['id', 'content', 'title'])
            ->map(fn($p) => [
                'title' => $p->title ?: "Post #{$p->id}",
                'subtitle' => substr(strip_tags($p->content['default'] ?? ''), 0, 50),
                'type' => 'Post',
                'link' => "/posts/{$p->id}/edit"
            ]);

        // Search Media
        $media = Media::where('user_id', $user->id)
            ->where('name', 'like', "%{$query}%")
            ->limit(5)
            ->get(['id', 'name'])
            ->map(fn($m) => [
                'title' => $m->name,
                'subtitle' => 'Media Library',
                'type' => 'Media',
                'link' => "/media"
            ]);

        // Search Social Accounts
        $accounts = SocialAccount::where('user_id', $user->id)
            ->where('name', 'like', "%{$query}%")
            ->limit(5)
            ->get(['id', 'name', 'provider'])
            ->map(fn($a) => [
                'title' => $a->name,
                'subtitle' => "Social Account (" . ucfirst($a->provider) . ")",
                'type' => 'Account',
                'link' => "/social-accounts"
            ]);

        return response()->json([
            'results' => $posts->concat($media)->concat($accounts)
        ]);
    }
}
