<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Http\Requests\Chat\SearchChatsRequest;
use App\Http\Requests\Chat\TypingRequest;
use App\Http\Requests\Chat\UpdateConversationContactRequest;
use Illuminate\Http\Request;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReaction;
use Illuminate\Support\Facades\Auth;
use App\Services\Chat\Actions\ArchiveConversationAction;
use App\Services\Chat\Actions\DeleteConversationAction;
use App\Services\Chat\Actions\ListConversationsAction;
use App\Services\Chat\Actions\MarkConversationReadAction;
use App\Services\Chat\Actions\SearchConversationsAction;
use App\Services\Chat\Actions\ShowConversationAction;
use App\Services\Chat\Actions\SyncConversationsAction;
use App\Services\Chat\Actions\UpdateConversationContactAction;
use App\Services\Chat\Actions\BroadcastTypingAction;
use App\Services\Chat\Actions\SendMessageAction;
use App\Services\Chat\Actions\AddReactionAction;
use App\Services\Chat\Actions\UnsendMessageAction;
use App\Services\Chat\Actions\GetSmartRepliesAction;
use App\Services\Chat\Actions\InitiateCallAction;
use App\Services\Chat\Actions\AcceptCallAction;
use App\Services\Chat\Actions\EndCallAction;
use App\Services\Chat\Actions\SignalAction;
use App\Http\Requests\Chat\SendMessageRequest;
use App\Http\Controllers\Api\AttachmentProxyController;

class ChatController extends Controller
{
    use \App\Traits\SanitizesUtf8;

    public function __construct(
        protected ListConversationsAction $listConversationsAction,
        protected SearchConversationsAction $searchConversationsAction,
        protected MarkConversationReadAction $markConversationReadAction,
        protected ShowConversationAction $showConversationAction,
        protected ArchiveConversationAction $archiveConversationAction,
        protected DeleteConversationAction $deleteConversationAction,
        protected UpdateConversationContactAction $updateConversationContactAction,
        protected BroadcastTypingAction $broadcastTypingAction,
        protected SyncConversationsAction $syncConversationsAction,
        protected SendMessageAction $sendMessageAction,
        protected AddReactionAction $addReactionAction,
        protected UnsendMessageAction $unsendMessageAction,
        protected GetSmartRepliesAction $getSmartRepliesAction,
        protected InitiateCallAction $initiateCallAction,
        protected AcceptCallAction $acceptCallAction,
        protected EndCallAction $endCallAction,
        protected SignalAction $signalAction
    ) {
    }

    /**
     * List conversations for the authenticated user.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $limit = $request->input('limit', 20);
        $isArchived = $request->boolean('is_archived', false);
        $platform = $request->input('platform');

        $conversations = $this->listConversationsAction->handle($user, (int) $limit, $isArchived, $platform);


        return response()->json([
            'success' => true,
            'data' => ConversationResource::collection($conversations->getCollection()),
            'meta' => [
                'current_page' => $conversations->currentPage(),
                'last_page' => $conversations->lastPage(),
                'per_page' => $conversations->perPage(),
                'total' => $conversations->total(),
            ]
        ]);
    }

    /**
     * Search conversations and messages.
     */
    public function search(SearchChatsRequest $request)
    {
        $searchQuery = $request->input('query');
        if (!$searchQuery) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $user = Auth::user();
        $conversations = $this->searchConversationsAction->handle($user, $searchQuery);

        return response()->json([
            'success' => true,
            'data' => ConversationResource::collection($conversations)
        ]);
    }

    public function markAsRead($id)
    {
        $conversation = $this->markConversationReadAction->handle(Auth::user(), (int) $id);
        if (!$conversation) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true]);
    }

    public function show($id)
    {
        $result = $this->showConversationAction->handle(Auth::user(), (int) $id);
        if (!$result) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }
        $conversation = $result['conversation'];
        $messages = $result['messages'];

        return response()->json([
            'success' => true,
            'data' => [
                'conversation' => new ConversationResource($conversation),
                'messages' => MessageResource::collection($messages->getCollection()),
                'meta' => [
                    'current_page' => $messages->currentPage(),
                    'last_page' => $messages->lastPage(),
                    'has_more' => $messages->hasMorePages(),
                ]
            ]
        ]);
    }

    public function send(SendMessageRequest $request, $id)
    {
        $result = $this->sendMessageAction->handle(Auth::user(), (int) $id, $request->all());

        if (!$result) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        if (!$result['success']) {
            return response()->json(
                [
                    'success' => false,
                    'error' => $result['error'],
                    'error_code' => $result['error_code'] ?? null,
                    'provider' => $result['provider'] ?? null,
                    'retryable' => $result['retryable'] ?? null,
                ],
                $result['status'] ?? 500
            );
        }

        return response()->json($result);
    }

    public function updateContact(UpdateConversationContactRequest $request, $id)
    {
        $conversation = $this->updateConversationContactAction->handle(Auth::user(), (int) $id, $request->validated());
        if (!$conversation) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => new ConversationResource($conversation)
        ]);
    }

    public function addReaction(Request $request, $id, $messageId)
    {
        $request->validate(['emoji' => 'required|string']);

        $result = $this->addReactionAction->handle(Auth::user(), (int) $id, (int) $messageId, $request->emoji);

        if (!$result) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true, 'data' => $result]);
    }

    public function unsend($id, $messageId)
    {
        $success = $this->unsendMessageAction->handle(Auth::user(), (int) $id, (int) $messageId);

        if (!$success) {
            return response()->json(['success' => false, 'error' => 'Unauthorized or Forbidden'], 403);
        }

        return response()->json(['success' => true]);
    }

    public function archive($id)
    {
        $conversation = $this->archiveConversationAction->handle(Auth::user(), (int) $id);
        if (!$conversation) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true, 'data' => ['is_archived' => $conversation->is_archived]]);
    }

    public function sync()
    {
        $this->syncConversationsAction->handle(Auth::user());

        return response()->json(['success' => true, 'message' => 'Sync process started.']);
    }

    public function destroy($id)
    {
        $deleted = $this->deleteConversationAction->handle(Auth::user(), (int) $id);
        if (!$deleted) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true, 'message' => 'Conversation deleted.']);
    }

    public function getSmartReplies(Request $request, $id)
    {
        $replies = $this->getSmartRepliesAction->handle(Auth::user(), (int) $id);
        if ($replies === null) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }
        return response()->json(['success' => true, 'data' => $replies]);
    }

    public function typing(TypingRequest $request, $id)
    {
        $ok = $this->broadcastTypingAction->handle(Auth::user(), (int) $id, $request->boolean('is_typing'));
        if (!$ok) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true]);
    }

    public function initiateCall(Request $request, $id)
    {
        $result = $this->initiateCallAction->handle(Auth::user(), (int) $id);
        if (!$result) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json($result);
    }

    public function acceptCall($id)
    {
        $ok = $this->acceptCallAction->handle(Auth::user(), (int) $id);
        if (!$ok) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true]);
    }

    public function endCall(Request $request, $id)
    {
        $ok = $this->endCallAction->handle(Auth::user(), (int) $id, (int) $request->input('duration', 0));
        if (!$ok) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true]);
    }

    public function signal(Request $request, $id)
    {
        $ok = $this->signalAction->handle(Auth::user(), (int) $id, $request->input('data'));
        if (!$ok) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true]);
    }
}
