<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\AI\ResilientAIService;
use App\Services\KnowledgeBase\KnowledgeBaseSearchService;
use Illuminate\Support\Facades\Log;

class GetSmartRepliesAction
{
    public function __construct(
        private readonly ResilientAIService $ai,
        private readonly KnowledgeBaseSearchService $kbSearch
    ) {
    }

    public function handle(User $user, int $conversationId): ?array
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return null;
        }

        $messages = Message::where('conversation_id', $conversationId)
            ->orderBy('created_at', 'desc')
            ->take(10)
            ->get()
            ->reverse()
            ->values();

        if ($messages->isEmpty()) {
            return [];
        }

        if ($messages->last()->is_from_me) {
            return [];
        }

        $lastUserMessage = $messages->last()->content ?? '';
        $kbEntries = $this->kbSearch->findRelevant($user, $lastUserMessage);
        
        $kbContext = "";
        if (!empty($kbEntries)) {
            $kbContext = "Use the following brand/knowledge base information ONLY if relevant:\n";
            foreach ($kbEntries as $entry) {
                $kbContext .= "- [{$entry['type']}] {$entry['title']}: {$entry['content']}\n";
            }
        }

        $context = "";
        foreach ($messages as $msg) {
            $sender = $msg->is_from_me ? "Me" : "Contact";
            $content = $msg->content ?? '[Media]';
            $context .= "{$sender}: {$content}\n";
        }

        $prompt = "Generate exactly one natural, friendly, and conversational reply for the 'Me' character based on the chat below.
" . ($kbContext ? $kbContext . "\n" : "") . "
The reply should:
- Sound like a real human, not a bot or command
- Be helpful, warm, and context-aware
- Complete a clear, logical thought
- Match the tone of the conversation
- Avoid emojis unless the chat already uses them

Return ONLY the reply text. Do not include quotes, labels, numbering, or explanations.
        Chat Context:
        {$context}";

        try {
            $result = $this->ai->generateContent($prompt);

            if (!$result['success']) {
                Log::warning("AI Suggested Replies failed: No success from service.");
                $replies = ['Checking this for you.'];
            } else {
                $content = trim(preg_replace('/^\d+\.\s+|^Me:\s+|^"|"$/m', '', $result['content']));
                $replies = $content ? [$content] : ['Checking this for you.'];
            }

            return $replies;
        } catch (\Exception $e) {
            Log::error("Smart Reply Error: " . $e->getMessage());
            return ['How can I help you?', 'I will get back to you.', 'Thanks for the info!'];
        }
    }
}
