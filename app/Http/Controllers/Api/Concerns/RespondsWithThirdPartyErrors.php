<?php

namespace App\Http\Controllers\Api\Concerns;

trait RespondsWithThirdPartyErrors
{
    protected function thirdPartyErrorResponse(
        string $message,
        string $provider,
        string $errorCode = 'THIRD_PARTY_API_FAILED',
        int $status = 502,
        bool $retryable = true
    ) {
        return response()->json([
            'success' => false,
            'error' => $message,
            'error_code' => $errorCode,
            'provider' => $provider,
            'retryable' => $retryable,
        ], $status);
    }
}

