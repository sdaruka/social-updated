<?php

namespace App\Services\Social\Actions;

use App\Services\Social\SocialAppCredentialService;
use App\Services\Social\SocialConfigService;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class InitSocialAuthAction
{
    public function __construct(
        private readonly SocialAppCredentialService $socialAppCredentialService
    ) {
    }

    public function handle(string $provider, int $userId): string
    {
        $scopes = SocialConfigService::getScopes($provider, 'manage');

        $driver = $provider;
        $withParams = [];

        if (in_array($provider, ['google', 'youtube'])) {
            $driver = 'google';
            $withParams = ['access_type' => 'offline', 'prompt' => 'consent select_account'];
        } elseif ($provider === 'linkedin') {
            $driver = 'linkedin-openid';
        }

        $socialApp = $this->socialAppCredentialService->resolve($provider);
        if ($socialApp) {
            $this->socialAppCredentialService->applyToConfig($provider, $socialApp);
        }

        $statePayload = json_encode([
            'user_id' => $userId,
            'csrf' => Str::random(40),
            'social_app_id' => $socialApp?->id,
        ]);
        $withParams['state'] = base64_encode($statePayload);

        /** @var \Laravel\Socialite\Two\AbstractProvider $auth */
        $auth = Socialite::driver($driver);
        if (method_exists($auth, 'scopes')) {
            $auth->scopes($scopes);
        }

        $callbackProvider = in_array($provider, ['google', 'youtube']) ? 'google' : $provider;

        return $auth
            ->with($withParams)
            ->redirectUrl(route('api.social-accounts.callback', $callbackProvider))
            ->redirect()
            ->getTargetUrl();
    }
}
