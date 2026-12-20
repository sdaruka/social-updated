<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ReplyTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReplyTemplateController extends Controller
{
    public function index()
    {
        $tenantId = Auth::user()->tenantId();
        return ReplyTemplate::where('tenant_id', $tenantId)->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'content' => 'required|string|max:2000',
            'platform' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ]);

        $data['tenant_id'] = Auth::user()->tenantId();
        $data['created_by'] = Auth::id();

        return ReplyTemplate::create($data);
    }

    public function update(Request $request, ReplyTemplate $replyTemplate)
    {
        $this->authorizeAccess($replyTemplate);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'content' => 'required|string|max:2000',
            'platform' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ]);

        $replyTemplate->update($data);

        return $replyTemplate;
    }

    public function destroy(ReplyTemplate $replyTemplate)
    {
        $this->authorizeAccess($replyTemplate);
        $replyTemplate->delete();

        return response()->json(['success' => true]);
    }

    private function authorizeAccess(ReplyTemplate $replyTemplate): void
    {
        $tenantId = Auth::user()->tenantId();
        if ($replyTemplate->tenant_id !== $tenantId) {
            abort(403, 'Unauthorized');
        }
    }
}
