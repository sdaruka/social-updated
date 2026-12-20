<?php

namespace App\Services\KnowledgeBase;

use App\Models\KnowledgeBase;
use App\Models\User;
use Illuminate\Support\Str;

class KnowledgeBaseSearchService
{
    /**
     * Simple keyword-based retrieval for tenant/user knowledge base entries.
     */
    public function findRelevant(User $user, string $query, int $limit = 4): array
    {
        $tokens = $this->tokenize($query);
        if (empty($tokens)) {
            return [];
        }

        $tenantId = $user->tenantId();
        $userIds = array_unique([$tenantId, $user->id]);

        $qb = KnowledgeBase::query()
            ->whereIn('user_id', $userIds)
            ->where('is_active', true);

        $qb->where(function ($q) use ($tokens) {
            foreach ($tokens as $token) {
                $like = '%' . $token . '%';
                $q->orWhere('title', 'like', $like)
                    ->orWhere('content', 'like', $like);
            }
        });

        $candidates = $qb->limit(20)->get(['title', 'content', 'type']);

        $scored = $candidates->map(function ($item) use ($tokens) {
            $score = 0;
            $title = strtolower((string) $item->title);
            $content = strtolower((string) $item->content);
            foreach ($tokens as $token) {
                if ($token === '') {
                    continue;
                }
                if (str_contains($title, $token)) {
                    $score += 2;
                }
                if (str_contains($content, $token)) {
                    $score += 1;
                }
            }

            return [
                'title' => (string) $item->title,
                'type' => (string) $item->type,
                'content' => Str::limit((string) $item->content, 800),
                'score' => $score,
            ];
        })->sortByDesc('score')->values()->take($limit)->all();

        return $scored;
    }

    private function tokenize(string $text): array
    {
        $normalized = strtolower(trim($text));
        $normalized = preg_replace('/[^a-z0-9\\s]+/', ' ', $normalized);
        $parts = preg_split('/\\s+/', (string) $normalized);
        $parts = array_filter($parts, fn ($p) => strlen($p) >= 3);
        $parts = array_values(array_unique($parts));

        return array_slice($parts, 0, 8);
    }
}
