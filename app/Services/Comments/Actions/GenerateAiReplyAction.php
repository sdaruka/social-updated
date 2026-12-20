<?php

namespace App\Services\Comments\Actions;

use App\Models\User;
use App\Services\AI\ResilientAIService;
use App\Services\KnowledgeBase\KnowledgeBaseSearchService;
use Illuminate\Support\Facades\Log;

class GenerateAiReplyAction
{
    public function __construct(
        private readonly ResilientAIService $ai,
        private readonly KnowledgeBaseSearchService $kbSearch
    ) {
    }

    /**
     * Handle the AI reply generation action.
     *
     * @param User $user
     * @param string $content
     * @param string $platform
     * @return array
     * @throws \Exception
     */
    public function handle(User $user, string $content, string $platform): array
    {
        $context = $this->kbSearch->findRelevant($user, $content);
        $contextText = $this->formatContext($context);

        $prompt = "Write a short, friendly, and engaging reply to this {$platform} comment: \"{$content}\".\n";
        if ($contextText !== '') {
            $prompt .= "Use the following brand/context information ONLY if relevant:\n{$contextText}\n";
        }
        $prompt .= "Return ONLY the reply text, no quotes.";

        $result = $this->ai->generateContent($prompt, [
            // Keep inbox replies stable by preferring Gemini first, then fallback chain.
            'provider' => 'gemini',
        ]);

        if (!$result['success']) {
            throw new \Exception($result['error'] ?? 'AI generation failed', 500);
        }

        return ['reply' => trim($result['content'], '"')];
    }

    private function formatContext(array $items): string
    {
        if (empty($items)) {
            return '';
        }

        $lines = [];
        foreach ($items as $item) {
            $title = $item['title'] ?? 'Untitled';
            $type = $item['type'] ?? 'note';
            $content = $item['content'] ?? '';
            $lines[] = "- [{$type}] {$title}: {$content}";
        }

        return implode("\n", $lines);
    }
}
