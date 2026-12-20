<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Http\Controllers\Api\Concerns\RespondsWithThirdPartyErrors;
use App\Http\Controllers\Controller;
use App\Http\Resources\CommentResource;
use App\Http\Requests\Inbox\AiReplyRequest;
use App\Http\Requests\Inbox\ReplyToCommentRequest;
use App\Models\Comment;
use App\Services\Comments\Actions\DeleteCommentAction;
use App\Services\Comments\Actions\GenerateAiReplyAction;
use App\Services\Comments\Actions\ListInboxCommentsAction;
use App\Services\Comments\Actions\MarkCommentSpamAction;
use App\Services\Comments\Actions\ReplyToCommentAction;
use App\Services\Comments\Actions\SyncInboxAction;
use App\Traits\SanitizesUtf8;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class InboxController extends Controller
{
    use SanitizesUtf8;
    use RespondsWithThirdPartyErrors;

    public function __construct(
        private readonly ListInboxCommentsAction $listAction,
        private readonly ReplyToCommentAction $replyAction,
        private readonly GenerateAiReplyAction $aiReplyAction,
        private readonly SyncInboxAction $syncAction,
        private readonly DeleteCommentAction $deleteAction,
        private readonly MarkCommentSpamAction $spamAction
    ) {
    }

    /**
     * List inbox comments/messages.
     */
    public function index(Request $request)
    {
        try {
            $filters = $request->only(['platform', 'account_id', 'unread_only']);
            $limit = (int) $request->get('limit', 20);

            $result = $this->listAction->handle(Auth::user(), $filters, $limit);
            $result['data'] = CommentResource::collection(collect($result['data'] ?? []));

            return response()->json($result);
        } catch (\Exception $e) {
            Log::error("Inbox index failed: " . $e->getMessage(), [
                'exception' => $e,
                'user_id' => Auth::id()
            ]);
            return response()->json([
                'success' => false,
                'error' => 'An error occurred while loading comments.'
            ], 500);
        }
    }

    /**
     * Reply to a comment.
     */
    public function reply(ReplyToCommentRequest $request, Comment $comment)
    {
        try {
            $reply = $this->replyAction->handle(Auth::user(), $comment, $request->input('content'));

            return response()->json([
                'success' => true,
                'message' => 'Reply sent.',
                'data' => $this->sanitizeDataUtf8($reply)
            ]);
        } catch (ThirdPartyApiException $e) {
            return $this->thirdPartyErrorResponse(
                $e->getMessage(),
                $e->provider(),
                $e->errorCode(),
                $e->status(),
                $e->retryable()
            );
        } catch (\Exception $e) {
            Log::error("Inbox reply failed: " . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], $e->getCode() ?: 500);
        }
    }

    /**
     * Trigger Sync.
     */
    public function sync()
    {
        $this->syncAction->handle(Auth::id());
        return response()->json(['success' => true, 'message' => 'Sync started in background.']);
    }

    /**
     * Delete a comment.
     */
    public function delete(Comment $comment)
    {
        try {
            $success = $this->deleteAction->handle(Auth::user(), $comment);

            if ($success) {
                return response()->json(['success' => true, 'message' => 'Comment deleted.']);
            }

            return response()->json(['success' => false, 'error' => 'Failed to delete locally.'], 500);
        } catch (ThirdPartyApiException $e) {
            return $this->thirdPartyErrorResponse(
                $e->getMessage(),
                $e->provider(),
                $e->errorCode(),
                $e->status(),
                $e->retryable()
            );
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], $e->getCode() ?: 500);
        }
    }

    /**
     * Generate AI Reply.
     */
    public function aiReply(AiReplyRequest $request)
    {
        try {
            $result = $this->aiReplyAction->handle(Auth::user(), $request->input('content'), $request->input('platform'));

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], $e->getCode() ?: 500);
        }
    }

    /**
     * Mark as Spam.
     */
    public function spam(Comment $comment)
    {
        try {
            $this->spamAction->handle(Auth::user(), $comment);
            return response()->json(['success' => true, 'message' => 'Marked as spam.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], $e->getCode() ?: 403);
        }
    }
}
