<?php

namespace App\Services\Facebook;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

abstract class BaseFacebookClient
{
    protected string $apiVersion = 'v24.0';
    protected string $baseUrl = 'https://graph.facebook.com';

    public function getWithPagination(string $url, array $params = [], bool $retryOnCursorError = true): Response
    {
        $response = Http::timeout(60)->get($url, $params);

        if (!$response->successful() && $retryOnCursorError) {
            $error = $response->json('error');
            if (isset($error['code']) && ($error['code'] == 613 || str_contains($error['message'] ?? '', 'Outdated Pagination Cursor'))) {
                Log::warning('Facebook v24.0: Outdated Pagination Cursor detected. Restarting request.');
                unset($params['after']);
                return Http::get($url, $params);
            }
        }

        return $response;
    }
}
