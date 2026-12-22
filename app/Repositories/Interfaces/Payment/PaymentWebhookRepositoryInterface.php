<?php

namespace App\Repositories\Interfaces\Payment;

interface PaymentWebhookRepositoryInterface
{
    public function recordIfNew(array $event): bool;

    public function markProcessed(string $externalId): void;
}
