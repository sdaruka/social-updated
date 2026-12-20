<?php

namespace App\Services\Social\Actions;

use App\Services\Social\SocialAppCredentialService;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

class HandleSocialCallbackAction
{
    public function __construct(
        private readonly ConnectSocialAccountAction $connectSocialAccountAction,
        private readonly PrepareFacebookPageSelectionAction $prepareFacebookPageSelectionAction,
        private readonly PrepareYouTubeChannelSelectionAction $prepareYouTubeChannelSelectionAction,
        private readonly SocialAppCredentialService $socialAppCredentialService
    ) {
    }

    public function handle(string $provider, ?string $state): array
    {
        $authState = $this->recoverUserFromState($provider, $state);
        if (!$authState) {
            return [
                'ok' => false,
                'redirect' => $this->frontendUrl('/social-accounts?status=error&message=' . urlencode('Authentication lost. Please try again.')),
            ];
        }
        $user = $authState['user'];
        $socialAppId = $authState['social_app_id'];

        $socialApp = $this->socialAppCredentialService->resolve($provider, $socialAppId);
        if ($socialApp) {
            $this->socialAppCredentialService->applyToConfig($provider, $socialApp);
        }

        $socialUser = $this->resolveSocialUser($provider);

        if ($provider === 'facebook') {
            $key = $this->prepareFacebookPageSelectionAction->handle($user, $provider, (string) $socialUser->token, $socialApp?->id);
            if ($key) {
                return [
                    'ok' => true,
                    'redirect' => $this->frontendUrl("/social-accounts/select-pages?key={$key}"),
                ];
            }
        } elseif (in_array($provider, ['google', 'youtube'], true)) {
            $key = $this->prepareYouTubeChannelSelectionAction->handle($user, $provider, $socialUser, $socialApp?->id);
            if ($key) {
                return [
                    'ok' => true,
                    'redirect' => $this->frontendUrl("/social-accounts/select-pages?key={$key}"),
                ];
            }
        }

        $this->connectSocialAccountAction->handle(
            $user,
            $provider,
            $socialUser,
            $socialUser->token,
            $socialUser->refreshToken,
            $socialUser->expiresIn,
            null,
            $socialApp?->id
        );

        return [
            'ok' => true,
            'redirect' => $this->frontendUrl('/social-accounts?status=success'),
        ];
    }

    /**
     * @return array{user: User, social_app_id: int|null}|null
     */
    private function recoverUserFromState(string $provider, ?string $state): ?array
    {
        Log::info("SocialCallback: Received callback for provider={$provider}", ['state_present' => !empty($state)]);

        if (!$state) {
            Log::error("SocialCallback: Missing state for provider={$provider}");
            return null;
        }

        $decoded = json_decode(base64_decode($state), true);
        $userId = $decoded['user_id'] ?? null;
        if (!$userId) {
            Log::error("SocialCallback: Could not decode user from state for provider={$provider}");
            return null;
        }

        $user = User::find($userId);
        if (!$user) {
            Log::error("SocialCallback: User not found from state for provider={$provider}", ['user_id' => $userId]);
            return null;
        }

        Log::info('SocialCallback: User recovered', ['user_id' => $user->id]);
        return [
            'user' => $user,
            'social_app_id' => isset($decoded['social_app_id']) ? (int) $decoded['social_app_id'] : null,
        ];
    }

    private function resolveSocialUser(string $provider): SocialiteUser
    {
        $driver = $provider;
        if (in_array($provider, ['google', 'youtube'], true)) {
            $driver = 'google';
        } elseif ($provider === 'linkedin') {
            $driver = 'linkedin-openid';
        }

        $socialite = Socialite::driver($driver);
        if (method_exists($socialite, 'stateless')) {
            $socialite->stateless();
        }

        return $socialite
            ->redirectUrl(route('api.social-accounts.callback', $provider))
            ->user();
    }

    private function frontendUrl(string $path): string
    {
        return config('app.frontend_url', config('app.url')) . $path;
    }
}
