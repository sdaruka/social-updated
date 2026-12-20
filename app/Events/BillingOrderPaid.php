<?php

namespace App\Events;

use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BillingOrderPaid
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly Invoice $invoice,
    ) {
    }
}
