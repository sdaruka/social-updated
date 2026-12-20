<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            'id' => data_get($r, 'id'),
            'social_account_id' => data_get($r, 'social_account_id'),
            'external_id' => data_get($r, 'external_id'),
            'external_post_id' => data_get($r, 'external_post_id'),
            'post_id' => data_get($r, 'post_id'),
            'parent_id' => data_get($r, 'parent_id'),
            'author_name' => data_get($r, 'author_name'),
            'author_avatar' => data_get($r, 'author_avatar'),
            'proxied_author_avatar' => data_get($r, 'proxied_author_avatar'),
            'content' => data_get($r, 'content'),
            'platform' => data_get($r, 'platform'),
            'is_reply_by_me' => data_get($r, 'is_reply_by_me'),
            'is_spam' => data_get($r, 'is_spam'),
            'is_read' => data_get($r, 'is_read'),
            'external_url' => data_get($r, 'external_url'),
            'published_at' => data_get($r, 'published_at'),
            'computed_external_post_title' => data_get($r, 'computed_external_post_title'),
            'computed_external_post_url' => data_get($r, 'computed_external_post_url'),
            'computed_thumbnail_url' => data_get($r, 'computed_thumbnail_url'),
            'external_post_title' => data_get($r, 'external_post_title'),
            'external_post_content' => data_get($r, 'external_post_content'),
            'external_post_thumbnail' => data_get($r, 'external_post_thumbnail'),
            'external_post_url' => data_get($r, 'external_post_url'),
            'attachment_url' => data_get($r, 'attachment_url'),
            'attachment_type' => data_get($r, 'attachment_type'),
            'is_auto_response' => data_get($r, 'is_auto_response'),
            'ai_confidence' => data_get($r, 'ai_confidence'),
            'ai_model' => data_get($r, 'ai_model'),
            'social_account' => data_get($r, 'social_account'),
            'post' => data_get($r, 'post'),
            'all_replies' => data_get($r, 'all_replies', data_get($r, 'all_replies', data_get($r, 'allReplies'))),
            'created_at' => data_get($r, 'created_at'),
            'updated_at' => data_get($r, 'updated_at'),
        ];
    }
}
