<?php

namespace App\Exceptions\Domain;

use RuntimeException;

class ThirdPartyApiException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly string $provider,
        private readonly string $errorCode = 'THIRD_PARTY_API_FAILED',
        private readonly int $status = 502,
        private readonly bool $retryable = true,
        private readonly array $context = []
    ) {
        parent::__construct($message);
    }

    public static function providerFailure(
        string $provider,
        string $message,
        string $errorCode = 'THIRD_PARTY_API_FAILED',
        int $status = 502,
        bool $retryable = true,
        array $context = []
    ): self {
        return new self($message, $provider, $errorCode, $status, $retryable, $context);
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function retryable(): bool
    {
        return $this->retryable;
    }

    public function context(): array
    {
        return $this->context;
    }
}

