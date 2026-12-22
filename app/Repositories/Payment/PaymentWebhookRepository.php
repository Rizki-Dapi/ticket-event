<?php

namespace App\Repositories\Payment;

use App\Repositories\Interfaces\Payment\PaymentWebhookRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Override;

class PaymentWebhookRepository implements PaymentWebhookRepositoryInterface
{
    #[Override]
    public function recordIfNew(array $event): bool
    {
        return DB::table('payment_webhook_events')
            ->insertOrIgnore([
                'provider' => 'stripe',
                'external_id' => $event['id'],
                'type' => $event['type'],
                'payload' => json_encode($event),
                'created_at' => now(),
                'updated_at' => now(),
            ]) === 1;
    }

    #[Override]
    public function markProcessed(string $externalId): void
    {
        DB::table('payment_webhook_events')
            ->where('external_id', $externalId)
            ->update([
                'processed_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
