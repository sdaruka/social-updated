<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EngagementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            'id' => data_get($r, 'id'),
            'tenant_id' => data_get($r, 'tenant_id'),
            'social_account_id' => data_get($r, 'social_account_id'),
            'platform' => data_get($r, 'platform'),
            'type' => data_get($r, 'type'),
            'direction' => data_get($r, 'direction'),
            'external_id' => data_get($r, 'external_id'),
            'external_post_id' => data_get($r, 'external_post_id'),
            'author_id' => data_get($r, 'author_id'),
            'author_name' => data_get($r, 'author_name'),
            'author_avatar' => data_get($r, 'author_avatar'),
            'content' => data_get($r, 'content'),
            'attachment_url' => data_get($r, 'attachment_url'),
            'attachment_type' => data_get($r, 'attachment_type'),
            'status' => data_get($r, 'status'),
            'is_read' => data_get($r, 'is_read'),
            'is_spam' => data_get($r, 'is_spam'),
            'sentiment' => data_get($r, 'sentiment'),
            'metadata' => data_get($r, 'metadata'),
            'published_at' => data_get($r, 'published_at'),
            'source_type' => data_get($r, 'source_type'),
            'source_id' => data_get($r, 'source_id'),
            'source' => data_get($r, 'source'),
            'social_account' => data_get($r, 'socialAccount'),
            'created_at' => data_get($r, 'created_at'),
            'updated_at' => data_get($r, 'updated_at'),
        ];
    }
}
