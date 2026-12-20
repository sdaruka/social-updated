<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeBase;
use Illuminate\Http\Request;

class KnowledgeBaseController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $items = $request->user()->knowledgeBases()
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $items
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'type' => 'required|string|in:faq,guide,brand,product,unstructured',
            'metadata' => 'nullable|array'
        ]);

        $item = $request->user()->knowledgeBases()->create($validated);

        return response()->json([
            'success' => true,
            'data' => $item
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(KnowledgeBase $knowledgeBase)
    {
        $this->authorizeAccess($knowledgeBase);

        return response()->json([
            'success' => true,
            'data' => $knowledgeBase
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, KnowledgeBase $knowledgeBase)
    {
        \Illuminate\Support\Facades\Log::info('KnowledgeBase Update Attempt', [
            'id' => $knowledgeBase->id,
            'user_id' => auth()->id(),
            'payload' => $request->all()
        ]);

        $this->authorizeAccess($knowledgeBase);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'content' => 'sometimes|required|string',
            'type' => 'sometimes|required|string|in:faq,guide,brand,product,unstructured',
            'is_active' => 'sometimes|boolean',
            'metadata' => 'nullable|array'
        ]);

        $status = $knowledgeBase->update($validated);

        // \Illuminate\Support\Facades\Log::info('KnowledgeBase Update Result', [
        //     'success' => $status,
        //     'id' => $knowledgeBase->id
        // ]);

        return response()->json([
            'success' => true,
            'data' => $knowledgeBase
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(KnowledgeBase $knowledgeBase)
    {
        $this->authorizeAccess($knowledgeBase);

        $knowledgeBase->delete();

        return response()->json([
            'success' => true,
            'message' => 'Knowledge base entry deleted successfully'
        ]);
    }

    /**
     * Authorize access to the knowledge base entry.
     */
    protected function authorizeAccess(KnowledgeBase $knowledgeBase)
    {
        if ((int) $knowledgeBase->user_id !== (int) auth()->id()) {
            \Illuminate\Support\Facades\Log::warning('KnowledgeBase Auth Failed', [
                'entry_user_id' => $knowledgeBase->user_id,
                'auth_user_id' => auth()->id()
            ]);
            abort(403, 'Unauthorized access to knowledge base entry.');
        }
    }
}
