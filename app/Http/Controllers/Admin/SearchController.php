<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Order;
use App\Models\Post;

class SearchController extends Controller
{
    public function globalSearch(Request $request)
    {
        $this->authorize('view_search');

        $query = $request->get('q');
        if (!$query || strlen($query) < 2) {
            return response()->json(['results' => []]);
        }

        $users = User::where('name', 'like', "%{$query}%")
            ->orWhere('email', 'like', "%{$query}%")
            ->limit(5)
            ->get(['id', 'name', 'email'])
            ->map(fn($u) => ['title' => $u->name, 'subtitle' => $u->email, 'type' => 'User', 'link' => "/admin/users?search={$u->email}"]);

        $orders = Order::where('gateway_transaction_id', 'like', "%{$query}%")
            ->orWhere('id', 'like', "%{$query}%")
            ->limit(5)
            ->get(['id', 'gateway_transaction_id'])
            ->map(fn($o) => ['title' => "Order #{$o->id}", 'subtitle' => $o->gateway_transaction_id, 'type' => 'Order', 'link' => "/admin/orders?search={$o->id}"]);

        $posts = Post::where('content', 'like', "%{$query}%")
            ->limit(5)
            ->get(['id', 'content'])
            ->map(fn($p) => ['title' => "Post #{$p->id}", 'subtitle' => substr($p->content, 0, 50), 'type' => 'Post', 'link' => "/admin/posts?search={$p->id}"]);

        return response()->json([
            'results' => $users->concat($orders)->concat($posts)
        ]);
    }
}
