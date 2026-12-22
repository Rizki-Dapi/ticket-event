<?php

namespace App\Listeners;

use App\Events\WebhookReceivedEvent;
use App\Services\Payment\StripeWebhookProcessorService;

class ProcessStripeWebhookListener
{
    /**
     * Create the event listener.
     */
    public function __construct(private readonly StripeWebhookProcessorService $processor) {}

    /**
     * Handle the event.
     */
    public function handle(WebhookReceivedEvent $event): void
    {
        $this->processor->handle($event->payload);
    }
}
