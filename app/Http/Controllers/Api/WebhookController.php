<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesWebhookEvents;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessWebhookJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    use HandlesWebhookEvents;

    public function handleFacebookWebhook(Request $request)
    {
        return $this->handleMetaWebhook($request, 'facebook');
    }

    public function handleInstagramWebhook(Request $request)
    {
        return $this->handleMetaWebhook($request, 'instagram');
    }

    public function handleTikTokWebhook(Request $request)
    {
        Cache::put('webhook_last_received_tiktok', now()->toIso8601String(), 86400);

        if ($request->isMethod('get')) {
            $challenge = $request->query('challenge') ?? $request->query('hub_challenge');
            if ($challenge) {
                return response($challenge, 200);
            }
        }

        if ($request->isMethod('post')) {
            $payload = $request->all();
            Log::info('TikTok webhook received raw', ['payload' => $payload]);

            ProcessWebhookJob::dispatch(
                'tiktok',
                $payload,
                (string) $request->getContent(),
                $request->headers->all()
            );

            return response('EVENT_RECEIVED', 200);
        }

        return response('Method Not Allowed', 405);
    }

    public function handleYouTubeWebhook(Request $request)
    {
        Cache::put('webhook_last_received_youtube', now()->toIso8601String(), 86400);

        if ($request->isMethod('get')) {
            $challenge = $request->query('hub_challenge');
            if ($challenge) {
                return response($challenge, 200);
            }
        }

        if ($request->isMethod('post')) {
            $payload = $request->all();
            Log::info('YouTube webhook received raw', ['payload' => $payload]);

            ProcessWebhookJob::dispatch(
                'youtube',
                $payload,
                (string) $request->getContent(),
                $request->headers->all()
            );

            return response('EVENT_RECEIVED', 200);
        }

        return response('Method Not Allowed', 405);
    }

    private function handleMetaWebhook(Request $request, string $platform)
    {
        Log::channel('facebook_webhooks')->info('DEBUG_CH: Webhook reached handleMetaWebhook method', [
            'platform' => $platform,
        ]);

        Cache::put("webhook_last_received_{$platform}", now()->toIso8601String(), 86400);

        if ($request->isMethod('get') && $request->query('hub_mode') === 'subscribe') {
            return $this->verifyWebhook($request);
        }

        if ($request->isMethod('post')) {
            $payload = $request->all();
            Log::channel('facebook_webhooks')->info('DEBUG_CH: Webhook received raw:', $payload);

            ProcessWebhookJob::dispatch(
                $platform,
                $payload,
                (string) $request->getContent(),
                $request->headers->all()
            );

            return response('EVENT_RECEIVED', 200);
        }

        return response('Method Not Allowed', 405);
    }
}
