<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Media;
use Illuminate\Support\Facades\Auth;

class StreamController extends Controller
{
    public function index()
    {
        $videos = Media::where('user_id', Auth::id())
            ->where('type', 'video')
            ->whereNotNull('processed_at') // Only valid videos
            ->latest()
            ->paginate(12);

        return view('live.studio', compact('videos'));
    }
}
