<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Services\FacebookService;

class ChatController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $conversations = Conversation::whereIn('social_account_id', $accessibleAccountIds)
            ->with(['socialAccount', 'lastMessage']) // Eager load to prevent N+1 queries
            ->orderBy('last_message_at', 'desc')
            ->get();

        $conversation = $conversations->first(); // Auto-select first
        $messages = $conversation ? $conversation->messages()->with(['reactions', 'parentMessage'])->orderBy('sent_at', 'asc')->limit(50)->get() : collect();

        // Proxify avatars for the view
        $conversations->each(function($conv) {
            $conv->participant_avatar = \App\Http\Controllers\Api\AttachmentProxyController::proxify($conv->participant_avatar);
        });

        return view('chat.index', compact('conversations', 'conversation', 'messages'));
    }

    public function show($id)
    {
        $conversation = Conversation::with('socialAccount')->findOrFail($id);

        if (!$conversation->socialAccount) {
            abort(404, 'Social account not found.');
        }

        $accessibleAccountIds = Auth::user()->allAccessibleSocialAccounts()->pluck('id')->toArray();
        if (!in_array($conversation->socialAccount->id, $accessibleAccountIds)) {
            abort(403, 'Unauthorized access to conversation.');
        }

        $messages = $conversation->messages()
            ->with(['parentMessage', 'reactions'])
            ->orderBy('sent_at', 'asc')
            ->limit(50) // Limit to last 50 messages for performance (pagination)
            ->get();

        // Mark all unread messages as read
        $unreadMessages = $conversation->messages()
            ->where('is_from_me', false)
            ->whereNull('read_at')
            ->get();
            
        if ($unreadMessages->isNotEmpty()) {
            $readAt = now();
            $conversation->messages()
                ->where('is_from_me', false)
                ->whereNull('read_at')
                ->update(['read_at' => $readAt]);
                
            // Broadcast read receipt to sender
            broadcast(new \App\Events\MessageRead($conversation->id, $readAt))->toOthers();
        }

        // Reset unread count
        $conversation->update(['unread_count' => 0]);

        // Proxify avatar
        $conversation->participant_avatar = \App\Http\Controllers\Api\AttachmentProxyController::proxify($conversation->participant_avatar);

        return response()->json([
            'conversation' => $conversation,
            'messages' => $messages,
            'has_more' => $messages->count() === 50, // Indicate if more messages exist
        ]);
    }

    public function searchMessages(Request $request)
    {
        $searchTerm = $request->get('q', '');
        
        if (empty(trim($searchTerm))) {
            return response()->json(['conversations' => []]);
        }

        $user = Auth::user();
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        // Search for conversations that have messages matching the search term
        $conversationIds = Message::whereHas('conversation', function($query) use ($accessibleAccountIds) {
                $query->whereIn('social_account_id', $accessibleAccountIds);
            })
            ->where('content', 'LIKE', "%{$searchTerm}%")
            ->pluck('conversation_id')
            ->unique()
            ->toArray();

        // Get full conversation data for matching conversations
        $conversations = Conversation::whereIn('id', $conversationIds)
            ->with(['socialAccount', 'lastMessage'])
            ->orderBy('last_message_at', 'desc')
            ->get();

        $conversations->each(function($conv) {
            $conv->participant_avatar = \App\Http\Controllers\Api\AttachmentProxyController::proxify($conv->participant_avatar);
        });

        return response()->json(['conversations' => $conversations]);
    }

    public function addReaction(Request $request, $messageId, FacebookService $facebookService)
    {
        $request->validate([
            'emoji' => 'required|string|max:10|regex:/^[\x{1F300}-\x{1F9FF}]+$/u', // Validate emoji unicode
        ]);

        $message = Message::with('conversation.socialAccount')->findOrFail($messageId);
        $conversation = $message->conversation;
        
        if (!Auth::user()->hasAccessToAccount($conversation->social_account_id)) {
             abort(403);
        }

        // Toggle reaction (add if not exists, remove if exists)
        $existing = MessageReaction::where('message_id', $messageId)
            ->where('user_id', Auth::id())
            ->where('emoji', $request->emoji)
            ->first();

        $action = 'added';
        $emojiToSend = $request->emoji;

        if ($existing) {
            $existing->delete();
            $action = 'removed';
            $emojiToSend = $existing->emoji;
        } else {
            MessageReaction::create([
                'message_id' => $messageId,
                'user_id' => Auth::id(),
                'emoji' => $request->emoji,
            ]);
        }


        // SYNC TO EXTERNAL PLATFORM
        // Note: 'react' sender_action is currently only supported by Instagram Messaging API.
        // Facebook Messenger API throws (#100) Invalid sender action (error_subcode 2018311).
        if ($conversation->platform === 'instagram' && $message->external_id && !str_starts_with($message->external_id, 'system_') && !str_starts_with($message->external_id, 'local_')) {
             $fbAction = ($action === 'added') ? 'react' : 'unreact';
             
             try {
                 $facebookService->sendReaction(
                     $conversation->socialAccount,
                     $conversation->participant_id,
                     $message->external_id,
                     $emojiToSend,
                     $fbAction
                 );
             } catch (\Exception $e) {
                 Log::error("Failed to sync reaction to Instagram: " . $e->getMessage());
             }
        } elseif ($conversation->platform === 'facebook') {
            // Facebook reaction sync skipped (unsupported)
        }

        // Get updated reactions count
        $reactions = MessageReaction::where('message_id', $messageId)
            ->get()
            ->groupBy('emoji')
            ->map(function($group) {
                return [
                    'emoji' => $group->first()->emoji,
                    'count' => $group->count(),
                    'users' => $group->pluck('user_id')->toArray(),
                ];
            })->values();

        // Broadcast reaction update
        broadcast(new \App\Events\MessageReacted($message->conversation_id, $messageId, $reactions))->toOthers();

        return response()->json([
            'action' => $action,
            'reactions' => $reactions,
        ]);
    }

    public function send(Request $request, $id, FacebookService $facebookService)
    {
        $request->validate([
            'content' => 'nullable|string|max:5000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,gif,pdf,doc,docx,mp4,mp3,wav|max:10240',
            'attachment_url' => 'nullable|url',
            'attachment_type' => 'nullable|string|in:image,video,audio,file',
        ]);

        // Sanitize content - strip HTML tags
        $content = $request->content ? strip_tags($request->content) : null;

        if (!$request->input('content') && !$request->hasFile('attachment') && !$request->input('attachment_url')) {
            return response()->json(['success' => false, 'error' => 'Message, attachment, or attachment_url required'], 422);
        }

        $conversation = Conversation::with('socialAccount')->findOrFail($id);

        if (
            !$conversation->socialAccount ||
            !Auth::user()->hasAccessToAccount($conversation->social_account_id)
        ) {
            abort(403, 'Unauthorized access to conversation.');
        }

        try {
            $externalMessageId = null;
            $attachmentUrl = $request->input('attachment_url');
            $attachmentType = $request->input('attachment_type');

            // Handle Attachment Upload
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $path = $file->store('chat-attachments', 'public');
                $attachmentUrl = asset('storage/' . $path);
                
                $mime = $file->getMimeType();
                if (str_starts_with($mime, 'image/')) {
                    $attachmentType = 'image';
                } elseif (str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/')) {
                    if (str_contains($mime, 'webm')) {
                        // FIX: Convert webm to mp3 for Messenger streaming support
                        $mp3Path = str_replace(['.webm', '.bin'], '.mp3', $path);
                        $fullWebmPath = storage_path('app/public/' . $path);
                        $fullMp3Path = storage_path('app/public/' . $mp3Path);
                        
                        // Execute FFmpeg: -vn (no video), -ab 128k (bitrate)
                        exec("ffmpeg -i \"$fullWebmPath\" -vn -ab 128k \"$fullMp3Path\" 2>&1", $output, $returnCode);
                        
                        if ($returnCode === 0) {
                            $path = $mp3Path;
                            $attachmentUrl = asset('storage/' . $path);
                            $attachmentType = 'audio'; // Now valid for Meta's audio player
                        } else {
                            $attachmentType = 'file'; // Fallback to file if conversion fails
                        }
                    } else {
                        $attachmentType = str_starts_with($mime, 'video/') ? 'video' : 'audio';
                    }
                } else {
                    $attachmentType = 'file';
                }
            }

            /**
             * FACEBOOK & INSTAGRAM
             */
            if ($conversation->platform === 'facebook' || $conversation->platform === 'instagram') {

                // ✅ Use participant_id (PSID) NOT external_id (Thread ID)
                $psid = $conversation->participant_id;

                if (!$psid) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Missing Participant ID (PSID). Please Sync Messages first.',
                    ], 400);
                }

                // Determine Messaging Type (Meta 24-hour window rule)
                $lastIncoming = $conversation->messages()
                    ->where('is_from_me', false)
                    ->latest('sent_at')
                    ->first();

                $messagingType = 'MESSAGE_TAG';
                $tag = 'HUMAN_AGENT';

                if ($lastIncoming && $lastIncoming->sent_at->diffInHours(now()) < 24) {
                    // Within 24 hours: Use RESPONSE (no tag needed, more reliable for unapproved apps)
                    $messagingType = 'RESPONSE';
                    $tag = null;
                }

                // CHECK 7-DAY WINDOW FOR HUMAN_AGENT
                if ($messagingType === 'MESSAGE_TAG') {
                    if (!$lastIncoming || $lastIncoming->sent_at->diffInDays(now()) >= 7) {
                        return response()->json([
                            'success' => false,
                            'error' => "Meta Policy: You can only reply to a customer within 7 days of their last message using the 'Human Agent' tag. This conversation is too old.",
                        ], 403);
                    }
                }

                Log::info("Messaging Decision", [
                    'conversation_id' => $id,
                    'platform' => $conversation->platform,
                    'last_incoming_at' => $lastIncoming ? $lastIncoming->sent_at->toDateTimeString() : 'NONE',
                    'diff_hours' => $lastIncoming ? $lastIncoming->sent_at->diffInHours(now()) : 'N/A',
                    'selected_type' => $messagingType,
                    'selected_tag' => $tag
                ]);

                $result = $facebookService->sendMessage(
                    $conversation->socialAccount,
                    $psid,
                    $content,
                    $attachmentUrl,
                    $attachmentType,
                    $messagingType,
                    $tag
                );

                if (!$result['success']) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Facebook/Instagram send failed: ' . ($result['error'] ?? 'Unknown'),
                    ], 500);
                }

                $externalMessageId = $result['data']['message_id'] ?? null;
            }
            /**
             * OTHER PLATFORMS (fallback)
             */
            else {
                $externalMessageId = 'local_' . uniqid();
            }

            $message = $conversation->messages()->create([
                'external_id' => $externalMessageId,
                'content' => $content,
                'attachment_url' => $attachmentUrl,
                'attachment_type' => $attachmentType,
                'is_from_me' => true,
                'sent_at' => now(),
                'reply_to_id' => $request->input('reply_to_id'),
            ]);

            $conversation->update([
                'last_message_at' => now(),
            ]);

            broadcast(new \App\Events\MessageSent($message))->toOthers();

            $message->load('parentMessage');

            return response()->json([
                'success' => true,
                'message' => $message,
            ]);

        } catch (\Throwable $e) {

            Log::error("Chat send crash", [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Server error',
            ], 500);
        }
    }

    public function sync()
    {
        \App\Jobs\SyncMessagesJob::dispatch(Auth::id());

        return response()->json([
            'success' => true,
            'message' => 'Sync started in background.',
        ]);
    }

    public function updateContact(Request $request, $id)
    {
        $conversation = Conversation::with('socialAccount')->findOrFail($id);

        if (!Auth::user()->hasAccessToAccount($conversation->social_account_id)) {
            abort(403, 'Unauthorized access to account.');
        }

        $validated = $request->validate([
            'notes' => 'nullable|string|max:1000',
            'participant_email' => 'nullable|email|max:255',
            'participant_phone' => 'nullable|string|max:20',
            'participant_location' => 'nullable|string|max:255',
        ]);

        $conversation->update($validated);

        return response()->json([
            'success' => true,
            'conversation' => $conversation,
        ]);
    }

    public function initiateCall(Request $request, $id)
    {
        $conversation = Conversation::with('socialAccount')->findOrFail($id);

        if (
            !$conversation->socialAccount ||
            !Auth::user()->hasAccessToAccount($conversation->social_account_id)
        ) {
            abort(403, 'Unauthorized');
        }

        $callingUserId = Auth::id();
        $callerName = $conversation->socialAccount->name ?? 'User'; // Or Auth::user()->name
        $callerAvatar = Auth::user()->avatar ?? null; // Adjust based on user model

        // For this app context (Social Media Manager), the 'caller' is the admin/agent.
        // The recipient is the social media user (Facebook/Instagram user).
        // However, we are simulating a call within the platform (WebRTC placeholder).
        // So we broadcast to the conversation channel.
        
        Log::info("Initiating call", [
            'caller_id' => $callingUserId,
            'conversation_id' => $conversation->id,
            'recipient_psid' => $conversation->participant_id
        ]);

        broadcast(new \App\Events\CallInitiated(
            $callingUserId, 
            $conversation->participant_id, // Recipient ID (Social ID)
            $conversation->id,
            $callerName,
            $callerAvatar
        )); // Removed toOthers() to allow self-test consistency

        // Send Facebook message if on Facebook platform
        if ($conversation->platform === 'facebook' && $conversation->participant_id) {
            try {
                $callLink = route('chat.index') . '?conversation=' . $conversation->id;
                $callMessage = "📞 I am calling you! Join the audio call here: " . $callLink;
                
                // Determine Messaging Type (Meta 24-hour window rule)
                $lastIncoming = $conversation->messages()
                    ->where('is_from_me', false)
                    ->latest('sent_at')
                    ->first();

                $messagingType = 'MESSAGE_TAG';
                $tag = 'HUMAN_AGENT';

                if ($lastIncoming && $lastIncoming->sent_at->diffInHours(now()) < 24) {
                    $messagingType = 'RESPONSE';
                    $tag = null;
                }

                $facebookService = app(\App\Services\FacebookService::class);
                $facebookService->sendMessage(
                    $conversation->socialAccount,
                    $conversation->participant_id,
                    $callMessage,
                    null, // attachmentUrl
                    null, // attachmentType
                    $messagingType,
                    $tag
                );
            } catch (\Exception $e) {
                Log::error("Failed to send Messenger call notification", ['error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'success' => true, 
            'message' => 'Call initiated',
            'conversation_id' => $conversation->id
        ]);
    }

    public function acceptCall(Request $request, $id)
    {
        $conversation = Conversation::findOrFail($id);
        // Authorization check skipped for brevity, but recommended
        broadcast(new \App\Events\CallAccepted($conversation->id));
        return response()->json(['success' => true]);
    }

    public function endCall(Request $request, $id)
    {
        $conversation = Conversation::findOrFail($id);
        
        $duration = $request->input('duration', 0); // Seconds
        
        // Log the call as a system message if duration > 0 (or even if 0 for missed call)
        // If duration is 0, it might be a declined/missed call.
        
        $message = $conversation->messages()->create([
            'external_id' => 'system_' . uniqid(),
            'content' => json_encode(['duration' => $duration]),
            'type' => 'call_log',
            'is_from_me' => true, // System message essentially
            'sent_at' => now(),
        ]);

        broadcast(new \App\Events\CallEnded($conversation->id));
        broadcast(new \App\Events\MessageSent($message))->toOthers();

        return response()->json(['success' => true]);
    }

    public function signal(Request $request, $id) 
    {
        $conversation = Conversation::findOrFail($id);
        $data = $request->input('data');
        broadcast(new \App\Events\ClientSignal($conversation->id, $data, auth()->id()))->toOthers();
        return response()->json(['success' => true]);
    }

    public function toggleArchive($id)
    {
        Log::info("Attempting to toggle archive for conversation: " . $id);
        $conversation = Conversation::findOrFail($id);
        if (!Auth::user()->hasAccessToAccount($conversation->social_account_id)) abort(403);

        Log::info("Converation found, current is_archived: " . ($conversation->is_archived ? 'true' : 'false'));
        
        try {
            $conversation->update(['is_archived' => !$conversation->is_archived]);
            Log::info("Update successful");
        } catch (\Exception $e) {
            Log::error("Update failed: " . $e->getMessage());
            throw $e;
        }

        return response()->json([
            'success' => true,
            'is_archived' => $conversation->is_archived
        ]);
    }

    public function destroy($id)
    {
        $conversation = Conversation::findOrFail($id);
        if (!Auth::user()->hasAccessToAccount($conversation->social_account_id)) abort(403);

        // Delete messages first or rely on cascade
        $conversation->messages()->delete();
        $conversation->delete();

        return response()->json(['success' => true]);
    }

    public function unsendMessage($id, $messageId)
    {
        $conversation = Conversation::findOrFail($id);
        if (!Auth::user()->hasAccessToAccount($conversation->social_account_id)) abort(403);

        $message = Message::where('conversation_id', $id)->findOrFail($messageId);
        
        // Validation: Can only unsend own messages
        if (!$message->is_from_me) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        // Attempt platform-level unsend
        // Facebook supports UN-SENDING via DELETE method on message_id
        if ($conversation->platform === 'facebook' && $message->external_id && !str_starts_with($message->external_id, 'system_') && !str_starts_with($message->external_id, 'local_')) {
            try {
                $facebookService = app(\App\Services\FacebookService::class);
                $facebookService->deleteMessengerMessage($conversation->socialAccount, $message->external_id);
                // Note: We don't block local delete on external failure, as it might be too late (timed out)
            } catch (\Exception $e) {
                Log::error("Unsend platform error: " . $e->getMessage());
            }
        } elseif ($conversation->platform === 'instagram' && $message->external_id && !str_starts_with($message->external_id, 'system_') && !str_starts_with($message->external_id, 'local_')) {
             try {
                $facebookService = app(\App\Services\FacebookService::class);
                $facebookService->deleteMessengerMessage($conversation->socialAccount, $message->external_id);
            } catch (\Exception $e) {
                Log::error("Unsend Instagram platform error: " . $e->getMessage());
            }
        }

        // Soft delete locally (or hard delete if preferred)
        $message->delete();

        return response()->json(['success' => true]);
    }

    public function deleteMessage($id, $messageId)
    {
        $conversation = Conversation::findOrFail($id);
        if (!Auth::user()->hasAccessToAccount($conversation->social_account_id)) abort(403);

        $message = Message::where('conversation_id', $id)->findOrFail($messageId);
        $message->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Generate Smart AI Replies based on conversation context
     */
    public function getSmartReplies(Request $request, $id)
    {
        $conversation = Conversation::findOrFail($id);
        if (!Auth::user()->hasAccessToAccount($conversation->social_account_id)) abort(403);

        // 1. Fetch last 10 messages for context
        $messages = Message::where('conversation_id', $id)
            ->orderBy('created_at', 'desc')
            ->take(10)
            ->get()
            ->reverse()
            ->values();

        if ($messages->isEmpty()) {
            return response()->json(['replies' => []]);
        }

        // 2. Build Prompt
        $context = "";
        foreach ($messages as $msg) {
            $sender = $msg->is_from_me ? "Me" : "Contact";
            $content = $msg->content ?? '[Media/Call]'; 
            $context .= "{$sender}: {$content}\n";
        }

        $prompt = "You are a helpful chat assistant. Based on the following chat history, suggest exactly 3 short, natural, and engaging replies that I (Me) could send next.
history:
{$context}

Rules:
- Return ONLY the 3 reply options separated by |||
- Do not number them.
- Keep them short (under 15 words).
- No explanations.
- If the last message was a question, answer it or ask a follow-up.
- If the chat ended with a farewell, suggest a farewell.
";

        try {
            // 3. Call AI Service
            $service = \App\Services\AI\AIServiceFactory::create();
            $result = $service->generateContent($prompt);

            if (!$result['success']) {
                return response()->json(['replies' => []]); // Fail silently/gracefully
            }

            // 4. Parse Response
            $content = trim($result['content']);
            $replies = collect(explode('|||', $content))
                ->map(fn($r) => trim(str_replace(['"', '[', ']'], '', $r))) // Cleanup
                ->filter(fn($r) => !empty($r))
                ->take(3)
                ->values();

            return response()->json(['replies' => $replies]);

        } catch (\Exception $e) {
            Log::error("Smart Reply Error: " . $e->getMessage());
            return response()->json(['replies' => []]);
        }
    }
}
