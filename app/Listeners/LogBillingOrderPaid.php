<?php

namespace App\Listeners;

use App\Events\BillingOrderPaid;
use Illuminate\Support\Facades\Log;

class LogBillingOrderPaid
{
    public function handle(BillingOrderPaid $event): void
    {
        Log::info('Billing order paid event handled', [
            'order_id' => $event->order->id,
            'invoice_id' => $event->invoice->id,
            'user_id' => $event->order->user_id,
            'gateway' => $event->order->gateway,
            'amount' => $event->order->amount,
            'currency' => $event->order->currency,
        ]);
    }
}
