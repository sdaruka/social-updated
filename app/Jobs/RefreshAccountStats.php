<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\SocialAccount;
use App\Services\Social\TikTokService;
use App\Services\Social\YouTubeService;
use App\Services\Social\FacebookService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Log;

class RefreshAccountStats implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, \App\Traits\HasStructuredLogs;

    protected $userId;

    /**
     * Create a new job instance.
     */
    public function __construct($userId = null)
    {
        $this->userId = $userId;
    }

    /**
     * Execute the job.
     */
    public function handle(TikTokService $tikTokService, YouTubeService $youTubeService, FacebookService $facebookService): void
    {
        // 1. TikTok Accounts
        $tiktokAccounts = SocialAccount::where('provider', 'tiktok')
            ->where('is_active', true)
            ->when($this->userId, function ($q) {
                $q->where('user_id', $this->userId);
            })
            ->get();
        foreach ($tiktokAccounts as $account) {
            $this->updateTikTokStats($account, $tikTokService);
        }

        // 2. YouTube Accounts (Google provider)
        // Check if metadata type is youtube_channel or simply provider google
        // Based on SocialAccountController storePages, type is 'youtube_channel'
        $youtubeAccounts = SocialAccount::where(function ($query) {
            $query->where('provider', 'youtube')
                ->orWhere(function ($q) {
                    $q->where('provider', 'google')->where('metadata->type', 'youtube_channel');
                });
        })
            ->where('is_active', true)
            ->when($this->userId, function ($q) {
                $q->where('user_id', $this->userId);
            })
            ->get();

        foreach ($youtubeAccounts as $account) {
            $this->updateYouTubeStats($account, $youTubeService);
        }

        // 3. Facebook & Instagram Accounts
        $fbIgAccounts = SocialAccount::whereIn('provider', ['facebook', 'instagram'])
            ->where('is_active', true)
            ->when($this->userId, function ($q) {
                $q->where('user_id', $this->userId);
            })
            ->get();
        foreach ($fbIgAccounts as $account) {
            if ($account->provider === 'facebook') {
                $this->updateFacebookAccountStats($account, $facebookService);
            } else {
                $this->updateInstagramAccountStats($account, $facebookService);
            }
        }
    }

    protected function updateTikTokStats($account, $tikTokService)
    {
        try {
            $response = $tikTokService->getUserStats($account);

            if ($response['success'] && !empty($response['data'])) {
                $userData = $response['data'];

                // FIX: Update the primary account fields so 'kathmandu3855' shows correctly
                $account->update([
                    'name' => $userData['display_name'] ?? $account->name, // This is the Display Name
                    'avatar' => $userData['avatar_url'] ?? $account->avatar,
                    'metadata' => array_merge($account->metadata ?? [], [
                        'username' => $userData['username'] ?? null,
                        'stats' => [
                            'follower_count' => $userData['follower_count'] ?? 0,
                            'following_count' => $userData['following_count'] ?? 0,
                            'likes_count' => $userData['likes_count'] ?? 0,
                            'updated_at' => now()->toDateTimeString()
                        ]
                    ])
                ]);
                Log::info("TikTok stats and username updated", $this->getLogContext(['account_id' => $account->id]));
            }
        } catch (\Exception $e) {
            if ($this->isDecryptFailure($e)) {
                $this->markReconnectRequired($account, 'token_decrypt_failed', $e->getMessage());
                Log::warning("RefreshAccountStats: TikTok token decrypt failed for account {$account->id}. Marked reconnect required.");
                return;
            }

            Log::error("RefreshAccountStats: TikTok Exception for account {$account->id}: " . $e->getMessage(), $this->getLogContext([
                'account_id' => $account->id,
                'provider' => $account->provider,
            ]));
        }
    }

    protected function updateYouTubeStats($account, $youTubeService)
    {
        try {
            $response = $youTubeService->getChannelStats($account);

            if ($response['success'] && !empty($response['data'])) {
                $stats = $response['data']['statistics'] ?? [];

                if ($stats) {
                    $account->update([
                        'metadata' => array_merge($account->metadata ?? [], [
                            'stats' => [
                                'follower_count' => $stats['subscriberCount'] ?? 0,
                                'media_count' => $stats['videoCount'] ?? 0,
                                'view_count' => $stats['viewCount'] ?? 0,
                                'updated_at' => now()->toDateTimeString()
                            ]
                        ])
                    ]);
                }
            }
        } catch (\Exception $e) {
            if ($this->isDecryptFailure($e)) {
                $this->markReconnectRequired($account, 'token_decrypt_failed', $e->getMessage());
                Log::warning("RefreshAccountStats: YouTube token decrypt failed for account {$account->id}. Marked reconnect required.");
                return;
            }

            Log::error("RefreshAccountStats: YouTube Exception", $this->getLogContext([
                'error' => $e->getMessage(),
                'account_id' => $account->id
            ]));
        }
    }

    protected function updateFacebookAccountStats($account, $facebookService)
    {
        try {
            $response = $facebookService->getPageStats($account);
            if ($response['success'] && !empty($response['data'])) {
                $stats = $response['data'];
                // fan_count (Likes), followers_count
                $account->update([
                    'metadata' => array_merge($account->metadata ?? [], [
                        'stats' => [
                            'follower_count' => $stats['fan_count'] ?? 0,
                            'updated_at' => now()->toDateTimeString()
                        ]
                    ])
                ]);
                // Log::info("Facebook Page stats updated", $this->getLogContext(['account_id' => $account->id]));
            } else {
                if ($this->isDecryptFailure($response['error'] ?? null)) {
                    $this->markReconnectRequired($account, 'token_decrypt_failed', (string) ($response['error'] ?? 'The payload is invalid.'));
                    Log::warning("RefreshAccountStats: Facebook decrypt failure detected for account {$account->id}. Marked reconnect required.");
                    return;
                }

                $error = json_decode($response['error'], true);
                if (isset($error['error']['code']) && $error['error']['code'] == 190) {
                    Log::warning("RefreshAccountStats: Facebook token expired for account {$account->id}. Marking as inactive.");
                    $account->update(['is_active' => false]);
                }
                Log::warning("RefreshAccountStats: Facebook Page fetch failed for account {$account->id}: " . json_encode($response));
            }
        } catch (\Exception $e) {
            if ($this->isDecryptFailure($e)) {
                $this->markReconnectRequired($account, 'token_decrypt_failed', $e->getMessage());
                Log::warning("RefreshAccountStats: Facebook token decrypt failed for account {$account->id}. Marked reconnect required.");
                return;
            }

            Log::error("RefreshAccountStats: Facebook Page Exception for account {$account->id}: " . $e->getMessage(), $this->getLogContext([
                'account_id' => $account->id,
                'provider' => $account->provider,
            ]));
        }
    }

    protected function updateInstagramAccountStats($account, $facebookService)
    {
        try {
            $response = $facebookService->getInstagramUserStats($account);
            if ($response['success'] && !empty($response['data'])) {
                $stats = $response['data'];
                // followers_count, media_count
                $account->update([
                    'metadata' => array_merge($account->metadata ?? [], [
                        'stats' => [
                            'follower_count' => $stats['followers_count'] ?? 0,
                            'media_count' => $stats['media_count'] ?? 0,
                            'biography' => $stats['biography'] ?? null,
                            'website' => $stats['website'] ?? null,
                            'updated_at' => now()->toDateTimeString()
                        ]
                    ])
                ]);
                Log::info("Instagram stats updated", $this->getLogContext(['account_id' => $account->id]));
            } else {
                if ($this->isDecryptFailure($response['error'] ?? null)) {
                    $this->markReconnectRequired($account, 'token_decrypt_failed', (string) ($response['error'] ?? 'The payload is invalid.'));
                    Log::warning("RefreshAccountStats: Instagram decrypt failure detected for account {$account->id}. Marked reconnect required.");
                    return;
                }

                $errorString = (string) ($response['error'] ?? '');
                $errorData = json_decode($errorString, true);
                if (isset($errorData['error']['code']) && $errorData['error']['code'] == 190) {
                    Log::warning("RefreshAccountStats: Instagram token expired for account {$account->id}. Marking as inactive.");
                    $account->update(['is_active' => false]);
                }
                Log::warning("RefreshAccountStats: Instagram fetch failed for account {$account->id}: " . json_encode($response));
            }
        } catch (\Exception $e) {
            if ($this->isDecryptFailure($e)) {
                $this->markReconnectRequired($account, 'token_decrypt_failed', $e->getMessage());
                Log::warning("RefreshAccountStats: Instagram token decrypt failed for account {$account->id}. Marked reconnect required.");
                return;
            }

            Log::error("RefreshAccountStats: Instagram Exception for account {$account->id}: " . $e->getMessage(), $this->getLogContext([
                'account_id' => $account->id,
                'provider' => $account->provider,
            ]));
        }
    }

    protected function isDecryptFailure(mixed $error): bool
    {
        if ($error instanceof DecryptException) {
            return true;
        }

        $message = is_string($error) ? $error : ($error instanceof \Throwable ? $error->getMessage() : '');
        $needle = strtolower(trim($message));

        if ($needle === '') {
            return false;
        }

        foreach ([
            'the payload is invalid',
            'payload is invalid',
            'decrypt',
            'decryption',
            'mac is invalid',
        ] as $marker) {
            if (str_contains($needle, $marker)) {
                return true;
            }
        }

        return false;
    }

    protected function markReconnectRequired(SocialAccount $account, string $reason, ?string $error = null): void
    {
        $meta = is_array($account->metadata) ? $account->metadata : [];
        $meta['reconnect_required'] = true;
        $meta['reconnect_reason'] = $reason;
        $meta['reconnect_marked_at'] = now()->toIso8601String();

        $refresh = is_array($meta['token_refresh'] ?? null) ? $meta['token_refresh'] : [];
        $refresh['last_status'] = 'failed';
        $refresh['last_attempt_at'] = now()->toIso8601String();
        $refresh['last_error'] = $error;
        $meta['token_refresh'] = $refresh;

        $account->update([
            'is_active' => false,
            'metadata' => $meta,
        ]);
    }
}

