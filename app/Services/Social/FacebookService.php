<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Services\Facebook\AccountClient;
use App\Services\Facebook\ChatClient;
use App\Services\Facebook\MediaClient;
use App\Services\Facebook\PublishClient;
use App\Services\Facebook\StatsClient;

class FacebookService
{
    public function __construct(
        private ?AccountClient $accountClient = null,
        private ?PublishClient $publishClient = null,
        private ?StatsClient $statsClient = null,
        private ?MediaClient $mediaClient = null,
        private ?ChatClient $chatClient = null
    ) {
        $this->accountClient ??= app(AccountClient::class);
        $this->publishClient ??= app(PublishClient::class);
        $this->statsClient ??= app(StatsClient::class);
        $this->mediaClient ??= app(MediaClient::class);
        $this->chatClient ??= app(ChatClient::class);
    }

    public function getWithPagination($url, $params = [], $retryOnCursorError = true)
    {
        return $this->chatClient->getWithPagination((string) $url, (array) $params, (bool) $retryOnCursorError);
    }

    public function getPageStats(SocialAccount $account)
    {
        return $this->statsClient->getPageStats($account);
    }

    public function getInstagramUserStats(SocialAccount $account)
    {
        return $this->statsClient->getInstagramUserStats($account);
    }

    public function exchangeForLongLivedToken($shortLivedToken)
    {
        return $this->accountClient->exchangeForLongLivedToken($shortLivedToken);
    }

    public function ensureValidToken(SocialAccount $account, bool $force = false)
    {
        return $this->accountClient->ensureValidToken($account, $force);
    }

    public function ensureScopes(SocialAccount $account, array $requiredScopes, string $context = 'operation')
    {
        return $this->accountClient->ensureScopes($account, $requiredScopes, $context);
    }

    public function refreshProfileData(SocialAccount $account)
    {
        return $this->accountClient->refreshProfileData($account);
    }

    public function subscribePageToWebhooks(string $pageId, string $pageToken): array
    {
        return $this->accountClient->subscribePageToWebhooks($pageId, $pageToken);
    }

    public function createLiveVideo(SocialAccount $account, $title, $description = '')
    {
        return $this->publishClient->createLiveVideo($account, $title, $description);
    }

    public function publishToFacebookPage(SocialAccount $account, $message, $mediaFiles = [], $link = null)
    {
        return $this->publishClient->publishToFacebookPage($account, $message, $mediaFiles, $link);
    }

    public function publishReelToFacebookPage(SocialAccount $account, $message, $videoPath)
    {
        return $this->publishClient->publishReelToFacebookPage($account, $message, $videoPath);
    }

    public function publishToInstagram(SocialAccount $account, $caption, $mediaFiles = [])
    {
        return $this->publishClient->publishToInstagram($account, $caption, $mediaFiles);
    }

    public function getPostStats(SocialAccount $account, $postId)
    {
        return $this->statsClient->getPostStats($account, $postId);
    }

    public function getInstagramStats(SocialAccount $account, $mediaId)
    {
        return $this->statsClient->getInstagramStats($account, $mediaId);
    }

    public function getDemographics(SocialAccount $account)
    {
        return $this->statsClient->getDemographics($account);
    }

    public function getFacebookPageMedia(SocialAccount $account, $limit = 20)
    {
        return $this->mediaClient->getFacebookPageMedia($account, $limit);
    }

    public function getInstagramMedia(SocialAccount $account, $limit = 20)
    {
        return $this->mediaClient->getInstagramMedia($account, $limit);
    }

    public function getMediaDetails(SocialAccount $account, $mediaId)
    {
        return $this->mediaClient->getMediaDetails($account, $mediaId);
    }

    public function deletePost(SocialAccount $account, $postId)
    {
        return $this->publishClient->deletePost($account, $postId);
    }

    public function syncConversations(SocialAccount $account)
    {
        return $this->chatClient->syncConversations($account);
    }

    public function getConversations(SocialAccount $account)
    {
        return $this->chatClient->getConversations($account);
    }

    public function getMessages(SocialAccount $account, $conversationId)
    {
        return $this->chatClient->getMessages($account, $conversationId);
    }

    public function sendMessage(SocialAccount $account, $recipientId, $message = null, $attachmentUrl = null, $attachmentType = null, $messagingType = 'MESSAGE_TAG', $tag = 'HUMAN_AGENT')
    {
        return $this->chatClient->sendMessage($account, $recipientId, $message, $attachmentUrl, $attachmentType, $messagingType, $tag);
    }

    public function deleteMessengerMessage(SocialAccount $account, $messageId)
    {
        return $this->chatClient->deleteMessengerMessage($account, (string) $messageId)['success'];
    }

    public function sendReaction(SocialAccount $account, $recipientId, $messageExternalId, $emoji, $action = 'react')
    {
        return $this->chatClient->sendReaction($account, (string) $recipientId, (string) $messageExternalId, (string) $emoji, (string) $action);
    }

    public function getUserProfile(string $psid, string $pageToken): ?array
    {
        return $this->chatClient->getUserProfile($psid, $pageToken);
    }
}
