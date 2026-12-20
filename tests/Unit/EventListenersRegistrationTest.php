<?php

namespace Tests\Unit;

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
use App\Providers\EventServiceProvider;
use Tests\TestCase;

class EventListenersRegistrationTest extends TestCase
{
    public function test_core_event_listeners_are_registered(): void
    {
        $provider = new EventServiceProvider(app());
        $listen = $this->readListenMap($provider);

        $this->assertSame([LogBillingOrderPaid::class], $listen[BillingOrderPaid::class] ?? []);
        $this->assertSame([LogBillingPaymentFailed::class], $listen[BillingPaymentFailed::class] ?? []);
        $this->assertSame([LogCommentReceived::class], $listen[CommentReceived::class] ?? []);
        $this->assertSame([LogCallInitiated::class], $listen[CallInitiated::class] ?? []);
        $this->assertSame([LogCallAccepted::class], $listen[CallAccepted::class] ?? []);
        $this->assertSame([LogCallEnded::class], $listen[CallEnded::class] ?? []);
        $this->assertSame([LogClientTyping::class], $listen[ClientTyping::class] ?? []);
        $this->assertSame([LogClientSignal::class], $listen[ClientSignal::class] ?? []);
        $this->assertSame([LogMessageSent::class], $listen[MessageSent::class] ?? []);
        $this->assertSame([LogMessageRead::class], $listen[MessageRead::class] ?? []);
        $this->assertSame([LogMessageReacted::class], $listen[MessageReacted::class] ?? []);
        $this->assertSame([LogMessageReactionUpdated::class], $listen[MessageReactionUpdated::class] ?? []);
        $this->assertSame([LogMediaProcessed::class], $listen[MediaProcessed::class] ?? []);
        $this->assertSame([LogMediaProcessingProgress::class], $listen[MediaProcessingProgress::class] ?? []);
    }

    /**
     * @return array<class-string, array<int, class-string>>
     */
    private function readListenMap(EventServiceProvider $provider): array
    {
        $property = new \ReflectionProperty($provider, 'listen');
        $property->setAccessible(true);

        /** @var array<class-string, array<int, class-string>> $listen */
        $listen = $property->getValue($provider);

        return $listen;
    }
}
