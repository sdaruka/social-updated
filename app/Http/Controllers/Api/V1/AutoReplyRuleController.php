<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AutoReplyRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AutoReplyRuleController extends Controller
{
    public function index()
    {
        $tenantId = Auth::user()->tenantId();
        return AutoReplyRule::with('template')
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'platform' => 'nullable|string|max:50',
            'match_type' => 'required|string|in:contains,regex',
            'pattern' => 'required|string|max:255',
            'template_id' => 'required|integer',
            'confidence_min' => 'numeric|min:0|max:1',
            'is_active' => 'boolean',
        ]);

        $data['tenant_id'] = Auth::user()->tenantId();
        $data['created_by'] = Auth::id();

        return AutoReplyRule::create($data);
    }

    public function update(Request $request, AutoReplyRule $autoReplyRule)
    {
        $this->authorizeAccess($autoReplyRule);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'platform' => 'nullable|string|max:50',
            'match_type' => 'required|string|in:contains,regex',
            'pattern' => 'required|string|max:255',
            'template_id' => 'required|integer',
            'confidence_min' => 'numeric|min:0|max:1',
            'is_active' => 'boolean',
        ]);

        $autoReplyRule->update($data);

        return $autoReplyRule->load('template');
    }

    public function destroy(AutoReplyRule $autoReplyRule)
    {
        $this->authorizeAccess($autoReplyRule);
        $autoReplyRule->delete();

        return response()->json(['success' => true]);
    }

    private function authorizeAccess(AutoReplyRule $autoReplyRule): void
    {
        $tenantId = Auth::user()->tenantId();
        if ($autoReplyRule->tenant_id !== $tenantId) {
            abort(403, 'Unauthorized');
        }
    }
}
