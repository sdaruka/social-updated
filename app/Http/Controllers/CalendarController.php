<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Post;

class CalendarController extends Controller
{
    /**
     * Show the calendar view.
     */
    public function index()
    {
        return view('calendar.index');
    }

    /**
     * Fetch events for FullCalendar.
     */
    public function events(Request $request)
    {
        $start = $request->query('start');
        $end = $request->query('end');

        // Fetch posts within range (or all if range not provided, though FullCalendar sends it)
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
            $color = '#3788d8'; // Default blue
            if ($post->status === 'published') {
                $color = '#28a745'; // Green
            } elseif ($post->status === 'failed') {
                $color = '#dc3545'; // Red
            } elseif ($post->status === 'draft') {
                 $color = '#6c757d'; // Gray
            } else {
                // Scheduled
                $color = '#ffc107'; // Yellow/Orange
            }

            // Provide a short title from content or use actual title
            $title = $post->title ?: mb_strimwidth(strip_tags($post->content), 0, 30, "...");
            if (empty($title)) {
                $title = 'Post #' . $post->id;
            }

            // Icons based on platforms (simple string for now)
            // FullCalendar doesn't render HTML in title by default without plugin, so keeping it simple.
            
            return [
                'id' => $post->id,
                'title' => $title,
                'start' => $post->scheduled_at->toIso8601String(),
                'color' => $color,
                'textColor' => ($post->status === 'scheduled') ? '#000000' : '#ffffff',
                'extendedProps' => [
                    'status' => $post->status,
                    'platforms' => $post->platforms,
                    'content_full' => mb_strimwidth(strip_tags($post->content), 0, 100, "...")
                ]
            ];
        });

        return response()->json($events);
    }

    /**
     * Update post schedule via Drag & Drop.
     */
    public function updateSchedule(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:posts,id',
            'start' => 'required|date'
        ]);

        $post = Auth::user()->posts()->findOrFail($request->id);

        if ($post->status === 'published') {
            return response()->json(['error' => 'Cannot reschedule published posts'], 422);
        }

        $post->scheduled_at = \Carbon\Carbon::parse($request->start);
        // If it was failed or draft, maybe move to scheduled? For now, just update time.
        // If it was 'failed', user might want to retry, so updating time alone might not be enough to trigger 'scheduled' status logic if we had a specialized scheduler. 
        // But assuming generic scheduled logic checks scheduled_at > now, this is fine.
        
        // Ensure status is scheduled if it was draft?
        if ($post->status === 'draft') {
            $post->status = 'scheduled';
        }

        $post->save();

        return response()->json(['success' => true]);
    }
}
