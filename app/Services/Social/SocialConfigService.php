<?php

namespace App\Services\Social;

class SocialConfigService
{
    /**
     * Get the required scopes for a given provider.
     * This is the single source of truth for OAuth scopes across the application.
     * 
     * @param string $provider
     * @return array
     */
    /**
     * Get the required scopes for a given provider.
     * 
     * @param string $provider
     * @param string $purpose 'manage' (default) or 'login'
     * @return array
     */
    public static function getScopes(string $provider, string $purpose = 'manage'): array
    {
        // Minimal scopes for Login/Auth
        if ($purpose === 'login') {
            return match ($provider) {
                'google', 'youtube', 'linkedin' => ['openid', 'profile', 'email'],
                'twitter' => ['users.read', 'tweet.read'],
                'tiktok' => ['user.info.basic'],
                default => ['email', 'public_profile'] // Facebook/Instagram defaults
            };
        }

        // Full scopes for Account Management
        return match ($provider) {
            'facebook' => [
                'email',
                'public_profile',
                'business_management',
                'pages_show_list',
                'pages_read_engagement',
                'pages_manage_metadata',
                'pages_read_user_content',
                'pages_manage_posts',
                'pages_manage_engagement',
                'pages_messaging',
                'read_insights',
                'instagram_basic',
                'instagram_content_publish',
                'instagram_manage_comments',
                'instagram_manage_insights',
                'instagram_manage_messages'
            ],
            'google', 'youtube' => [
                'https://www.googleapis.com/auth/youtube',
                'https://www.googleapis.com/auth/youtube.upload',
                'https://www.googleapis.com/auth/youtube.readonly',
                'https://www.googleapis.com/auth/youtube.force-ssl',
                'https://www.googleapis.com/auth/userinfo.email',
                'https://www.googleapis.com/auth/userinfo.profile',
                'openid'
            ],
            'tiktok' => [
                'user.info.basic',
                'user.info.profile',
                'user.info.stats',
                'video.list',
                'video.upload',
                'video.publish'
            ],
            'linkedin' => [
                'w_member_social',
                'r_liteprofile',
                'r_emailaddress',
                'openid',
                'profile',
                'email'
            ],
            'twitter' => [
                'tweet.read',
                'tweet.write',
                'users.read',
                'offline.access'
            ],
            'pinterest' => [
                'boards:read',
                'boards:write',
                'pins:read',
                'pins:write',
                'user_accounts:read'
            ],
            default => ['email']
        };
    }
}
