<?php

namespace App\Services\Replies;

use App\Models\ReplyTemplate;
use App\Models\User;

class ReplyTemplateService
{
    public function list(User $user)
    {
        $tenantId = $user->tenantId();

        return ReplyTemplate::where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get();
    }
}
