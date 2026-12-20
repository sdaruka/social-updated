<?php

namespace App\Services\Webhooks;

use Illuminate\Support\Facades\Log;

class WebhookSignatureVerifier
{
    public function verify(string $platform, string $rawBody, array $headers): bool
    {
        $enabled = (bool) config('webhooks.verify_signatures', true);
        if (!$enabled) {
            return true;
        }

        $secret = (string) config("webhooks.platforms.{$platform}.secret");
        if ($secret === '') {
            Log::info('Webhook signature verification skipped (no secret configured)', [
                'platform' => $platform,
            ]);
            return true;
        }

        $normalized = $this->normalizeHeaders($headers);

        return match ($platform) {
            'facebook', 'instagram' => $this->verifyMeta($rawBody, $secret, $normalized),
            'tiktok' => $this->verifyTikTok($rawBody, $secret, $normalized),
            'youtube' => $this->verifyYouTube($rawBody, $secret, $normalized),
            default => true,
        };
    }

    private function verifyMeta(string $rawBody, string $secret, array $headers): bool
    {
        $signature = $this->getHeader($headers, 'x-hub-signature-256');
        if ($signature === '') {
            return false;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
        return hash_equals($expected, $signature);
    }

    private function verifyTikTok(string $rawBody, string $secret, array $headers): bool
    {
        $signature = $this->getHeader($headers, 'x-tiktok-signature')
            ?: $this->getHeader($headers, 'x-tt-signature')
            ?: $this->getHeader($headers, 'tt-signature');

        if ($signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);
        $normalized = $this->stripAlgorithmPrefix($signature);

        if (hash_equals($expected, $normalized)) {
            return true;
        }

        $expectedBase64 = base64_encode(hex2bin($expected) ?: '');
        return $expectedBase64 !== '' && hash_equals($expectedBase64, $normalized);
    }

    private function verifyYouTube(string $rawBody, string $secret, array $headers): bool
    {
        $signature256 = $this->getHeader($headers, 'x-hub-signature-256');
        if ($signature256 !== '') {
            $expected256 = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
            return hash_equals($expected256, $signature256);
        }

        $signature = $this->getHeader($headers, 'x-hub-signature');
        if ($signature === '') {
            return false;
        }

        $expected = 'sha1=' . hash_hmac('sha1', $rawBody, $secret);
        return hash_equals($expected, $signature);
    }

    private function stripAlgorithmPrefix(string $signature): string
    {
        if (str_contains($signature, '=')) {
            [, $sig] = explode('=', $signature, 2);
            return $sig;
        }

        return $signature;
    }

    private function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $key => $value) {
            $lower = strtolower($key);
            if (is_array($value)) {
                $normalized[$lower] = (string) ($value[0] ?? '');
            } else {
                $normalized[$lower] = (string) $value;
            }
        }
        return $normalized;
    }

    private function getHeader(array $headers, string $key): string
    {
        return (string) ($headers[strtolower($key)] ?? '');
    }
}
