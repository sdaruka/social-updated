<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NormalizeApiErrorEnvelope
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!$request->is('api/*') || $response->getStatusCode() < 400) {
            return $response;
        }

        if (!$response instanceof JsonResponse) {
            return response()->json($this->buildEnvelope([], $response->getStatusCode()), $response->getStatusCode());
        }

        $data = $response->getData(true);
        if (!is_array($data)) {
            $data = [];
        }

        return new JsonResponse(
            $this->buildEnvelope($data, $response->getStatusCode()),
            $response->getStatusCode(),
            $response->headers->all()
        );
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildEnvelope(array $data, int $status): array
    {
        $message = $this->extractMessage($data, $status);
        $code = $this->extractCode($data, $status);
        $retryable = isset($data['retryable']) ? (bool) $data['retryable'] : $status >= 500;

        $envelope = $data;
        $envelope['success'] = false;
        if (isset($data['error']) && is_array($data['error'])) {
            $envelope['error'] = [
                'code' => is_string($data['error']['code'] ?? null) ? $data['error']['code'] : $code,
                'message' => is_string($data['error']['message'] ?? null) ? $data['error']['message'] : $message,
            ];
        } else {
            $envelope['error'] = $message;
        }
        $envelope['error_code'] = $code;
        $envelope['retryable'] = $retryable;

        if (!isset($envelope['provider']) && isset($data['error']['provider']) && is_string($data['error']['provider'])) {
            $envelope['provider'] = $data['error']['provider'];
        }

        if (!isset($envelope['details'])) {
            if (isset($data['errors']) && is_array($data['errors'])) {
                $envelope['details'] = $data['errors'];
            } elseif (isset($data['details'])) {
                $envelope['details'] = $data['details'];
            }
        }

        return $envelope;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function extractMessage(array $data, int $status): string
    {
        if (isset($data['error']['message']) && is_string($data['error']['message']) && $data['error']['message'] !== '') {
            return $data['error']['message'];
        }

        if (isset($data['error']) && is_string($data['error']) && $data['error'] !== '') {
            return $data['error'];
        }

        if (isset($data['message']) && is_string($data['message']) && $data['message'] !== '') {
            return $data['message'];
        }

        return $this->defaultMessage($status);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function extractCode(array $data, int $status): string
    {
        if (isset($data['error_code']) && is_string($data['error_code']) && $data['error_code'] !== '') {
            return $data['error_code'];
        }

        if (isset($data['error']['code']) && is_string($data['error']['code']) && $data['error']['code'] !== '') {
            return $data['error']['code'];
        }

        return match ($status) {
            400 => 'BAD_REQUEST',
            401 => 'UNAUTHORIZED',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            409 => 'CONFLICT',
            422 => 'VALIDATION_ERROR',
            429 => 'TOO_MANY_REQUESTS',
            default => $status >= 500 ? 'INTERNAL_SERVER_ERROR' : 'API_ERROR',
        };
    }

    private function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => 'Bad request.',
            401 => 'Unauthenticated.',
            403 => 'Forbidden.',
            404 => 'Resource not found.',
            405 => 'Method not allowed.',
            409 => 'Conflict.',
            422 => 'Validation failed.',
            429 => 'Too many requests.',
            default => $status >= 500 ? 'Internal server error.' : 'Request failed.',
        };
    }
}
