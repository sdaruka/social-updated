<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Changelog;
use Illuminate\Http\Request;

class ChangelogController extends Controller
{
    public function index()
    {
        $latest = Changelog::where('is_published', true)
            ->orderBy('release_date', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        return response()->json([
            'success' => true,
            'data' => $latest
        ]);
    }

    public function all()
    {
        $logs = Changelog::where('is_published', true)
            ->orderBy('release_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(10);

        return response()->json([
            'success' => true,
            'data' => $logs
        ]);
    }
}
