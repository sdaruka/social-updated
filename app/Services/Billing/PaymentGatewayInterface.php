<?php

namespace App\Services\Billing;

interface PaymentGatewayInterface
{
    /**
     * Create a new subscription or order.
     */
    public function createOrder(array $data): array;

    /**
     * Verify payment status.
     */
    public function verifyPayment(string $paymentId): bool;

    /**
     * Handle webhook events (e.g. renewal, cancellation).
     */
    public function handleWebhook(array $payload): void;

    /**
     * Get billing details for a specific plan.
     */
    public function getPlanDetails(string $planId): array;
}
