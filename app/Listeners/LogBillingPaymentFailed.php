<?php

namespace App\Listeners;

use App\Events\BillingPaymentFailed;
use Illuminate\Support\Facades\Log;

class LogBillingPaymentFailed
{
    public function handle(BillingPaymentFailed $event): void
    {
        Log::warning('Billing payment failed event handled', [
            'order_id' => $event->order->id,
            'user_id' => $event->order->user_id,
            'gateway' => $event->gateway,
            'reason' => $event->reason,
            'amount' => $event->order->amount,
            'currency' => $event->order->currency,
        ]);
    }
}
