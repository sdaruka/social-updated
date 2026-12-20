<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EngagementResource;
use App\Services\Engagements\Actions\ListEngagementsAction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class EngagementController extends Controller
{
    public function __construct(
        private readonly ListEngagementsAction $listAction
    ) {
    }

    public function index(Request $request)
    {
        try {
            $filters = $request->only(['platform', 'account_id', 'unread_only', 'type', 'status']);
            $limit = (int) $request->get('limit', 20);

            $result = $this->listAction->handle(Auth::user(), $filters, $limit);
            $result['data'] = EngagementResource::collection(collect($result['data'] ?? []));

            return response()->json($result);
        } catch (\Exception $e) {
            Log::error("Engagement index failed: " . $e->getMessage(), [
                'exception' => $e,
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'An error occurred while loading engagements.',
            ], 500);
        }
    }

    public function update(Request $request, \App\Models\Engagement $engagement)
    {
        $user = Auth::user();
        if (!$user->hasAccessToAccount($engagement->social_account_id)) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        $data = $request->validate([
            'status' => 'nullable|string|in:open,resolved,archived',
            'is_read' => 'nullable|boolean',
            'is_spam' => 'nullable|boolean',
        ]);

        $engagement->update($data);

        return response()->json(['success' => true, 'data' => new EngagementResource($engagement)]);
    }

    public function bulkUpdate(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            'status' => 'nullable|string|in:open,resolved,archived',
            'is_read' => 'nullable|boolean',
            'is_spam' => 'nullable|boolean',
        ]);

        $user = Auth::user();
        $ids = $data['ids'];

        $query = \App\Models\Engagement::whereIn('id', $ids);
        $engagements = $query->get(['id', 'social_account_id']);

        foreach ($engagements as $engagement) {
            if (!$user->hasAccessToAccount($engagement->social_account_id)) {
                return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
            }
        }

        $update = array_filter([
            'status' => $data['status'] ?? null,
            'is_read' => $data['is_read'] ?? null,
            'is_spam' => $data['is_spam'] ?? null,
        ], fn ($v) => $v !== null);

        if (!empty($update)) {
            \App\Models\Engagement::whereIn('id', $ids)->update($update);
        }

        return response()->json(['success' => true, 'updated' => count($ids)]);
    }
}
