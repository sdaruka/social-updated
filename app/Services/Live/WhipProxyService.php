<?php

namespace App\Services\Live;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WhipProxyService
{
    public function isEnabled(): bool
    {
        return (bool) config('live.webcam.whip.enabled', false)
            && (string) config('live.webcam.whip.endpoint', '') !== '';
    }

    /**
     * @param  array{rtmp_url?:string,broadcast_id?:string,provider?:string}  $context
     * @return array{answer_sdp:string,resource_url:?string}
     */
    public function createSession(string $offerSdp, array $context = []): array
    {
        if (!$this->isEnabled()) {
            throw new \RuntimeException('WHIP publishing is not configured on this server.', 501);
        }

        $endpoint = (string) config('live.webcam.whip.endpoint');
        $response = $this->client($this->headers($context))
            ->withBody($offerSdp, 'application/sdp')
            ->post($endpoint);

        if (!$response->successful()) {
            throw new \RuntimeException('WHIP session create failed: ' . $response->body(), $response->status());
        }

        $answerSdp = trim((string) $response->body());
        if ($answerSdp === '') {
            throw new \RuntimeException('WHIP endpoint returned empty SDP answer.', 502);
        }

        $location = $response->header('Location');
        $resourceUrl = $this->normalizeResourceUrl($endpoint, $location);

        return [
            'answer_sdp' => $answerSdp,
            'resource_url' => $resourceUrl,
        ];
    }

    public function deleteSession(?string $resourceUrl): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $target = trim((string) $resourceUrl);
        if ($target === '') {
            return;
        }

        $response = $this->client($this->headers([]))->delete($target);
        if ($response->failed() && !in_array($response->status(), [404, 410], true)) {
            throw new \RuntimeException('WHIP session delete failed: ' . $response->body(), $response->status());
        }
    }

    /**
     * @param  array<string,string>  $headers
     */
    private function client(array $headers): PendingRequest
    {
        $request = Http::timeout(20)
            ->accept('application/sdp')
            ->withHeaders($headers);

        if ((bool) config('live.webcam.whip.insecure_tls', false)) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    /**
     * @param  array{rtmp_url?:string,broadcast_id?:string,provider?:string}  $context
     * @return array<string,string>
     */
    private function headers(array $context): array
    {
        $headers = [];

        $token = trim((string) config('live.webcam.whip.token', ''));
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        $rtmpHeader = trim((string) config('live.webcam.whip.rtmp_target_header', ''));
        $rtmpUrl = trim((string) ($context['rtmp_url'] ?? ''));
        if ($rtmpHeader !== '' && $rtmpUrl !== '') {
            $headers[$rtmpHeader] = $rtmpUrl;
        }

        $streamHeader = trim((string) config('live.webcam.whip.stream_id_header', ''));
        $broadcastId = trim((string) ($context['broadcast_id'] ?? ''));
        if ($streamHeader !== '' && $broadcastId !== '') {
            $headers[$streamHeader] = $broadcastId;
        }

        $providerHeader = trim((string) config('live.webcam.whip.provider_header', ''));
        $provider = trim((string) ($context['provider'] ?? ''));
        if ($providerHeader !== '' && $provider !== '') {
            $headers[$providerHeader] = $provider;
        }

        return $headers;
    }

    private function normalizeResourceUrl(string $endpoint, ?string $location): ?string
    {
        if ($location === null || trim($location) === '') {
            return null;
        }

        $location = trim($location);
        if (Str::startsWith($location, ['http://', 'https://'])) {
            return $location;
        }

        if (Str::startsWith($location, '/')) {
            $parts = parse_url($endpoint);
            if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
                return $location;
            }
            $port = isset($parts['port']) ? ':' . $parts['port'] : '';
            return "{$parts['scheme']}://{$parts['host']}{$port}{$location}";
        }

        return rtrim($endpoint, '/') . '/' . ltrim($location, '/');
    }
}

