<?php

namespace App\Services\Live\Concerns;

trait ParsesRtmpUrl
{
    private function extractServerUrl(string $rtmpUrl): string
    {
        $parts = explode('/', $rtmpUrl);
        if (count($parts) >= 4) {
            return $parts[0] . '//' . $parts[2] . '/' . $parts[3];
        }

        return $rtmpUrl;
    }

    private function extractStreamKey(string $rtmpUrl): string
    {
        $parts = explode('/', $rtmpUrl);
        return (string) end($parts);
    }
}
