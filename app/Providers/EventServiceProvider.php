<?php

namespace App\Providers;

use App\Events\CallAccepted;
use App\Events\CallEnded;
use App\Events\CallInitiated;
use App\Events\ClientSignal;
use App\Events\ClientTyping;
use App\Events\BillingOrderPaid;
use App\Events\BillingPaymentFailed;
use App\Events\CommentReceived;
use App\Events\MediaProcessingProgress;
use App\Events\MediaProcessed;
use App\Events\MessageReacted;
use App\Events\MessageReactionUpdated;
use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Listeners\LogCallAccepted;
use App\Listeners\LogCallEnded;
use App\Listeners\LogCallInitiated;
use App\Listeners\LogClientSignal;
use App\Listeners\LogClientTyping;
use App\Listeners\LogBillingOrderPaid;
use App\Listeners\LogBillingPaymentFailed;
use App\Listeners\LogCommentReceived;
use App\Listeners\LogMediaProcessingProgress;
use App\Listeners\LogMediaProcessed;
use App\Listeners\LogMessageReacted;
use App\Listeners\LogMessageReactionUpdated;
use App\Listeners\LogMessageRead;
use App\Listeners\LogMessageSent;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        BillingOrderPaid::class => [
            LogBillingOrderPaid::class,
        ],
        BillingPaymentFailed::class => [
            LogBillingPaymentFailed::class,
        ],
        CommentReceived::class => [
            LogCommentReceived::class,
        ],
        CallInitiated::class => [
            LogCallInitiated::class,
        ],
        CallAccepted::class => [
            LogCallAccepted::class,
        ],
        CallEnded::class => [
            LogCallEnded::class,
        ],
        ClientTyping::class => [
            LogClientTyping::class,
        ],
        ClientSignal::class => [
            LogClientSignal::class,
        ],
        MessageSent::class => [
            LogMessageSent::class,
        ],
        MessageRead::class => [
            LogMessageRead::class,
        ],
        MessageReacted::class => [
            LogMessageReacted::class,
        ],
        MessageReactionUpdated::class => [
            LogMessageReactionUpdated::class,
        ],
        MediaProcessed::class => [
            LogMediaProcessed::class,
        ],
        MediaProcessingProgress::class => [
            LogMediaProcessingProgress::class,
        ],
    ];
}
