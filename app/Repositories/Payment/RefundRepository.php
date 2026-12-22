<?php

namespace App\Repositories\Payment;

use App\Enums\StatusOrderEnum;
use App\Enums\StatusPaymentEnum;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\RefundTicket;
use App\Models\Ticket;
use App\Repositories\Interfaces\Payment\RefundRepositoryInterface;
use Illuminate\Support\Collection;
use Override;

class RefundRepository implements RefundRepositoryInterface
{
    #[Override]
    public function findById(int $id): ?Refund
    {
        return Refund::find($id);
    }

    #[Override]
    public function findByPayment(Payment $payment): ?Refund
    {
        return Refund::where('payment_id', $payment->id)->latest('id')->first();
    }

    #[Override]
    public function findByProviderRefundId(string $providerRefundId): ?Refund
    {
        return Refund::where('provider_refund_id', $providerRefundId)->firstOrFail();
    }

    #[Override]
    public function findByIdempotencyKey(string $idempotencyKey): ?Refund
    {
        return Refund::where('idempotency_key', $idempotencyKey)->first();
    }

    public function create(array $data): Refund
    {
        return Refund::create($data);
    }

    #[Override]
    public function createOrFindByIdempotencyKey(string $key, array $data): Refund
    {
        return Refund::createOrFirst(
            ['idempotency_key' => $key],
            $data
        );
    }

    #[Override]
    public function findByIdForUpdate(int $id): Refund
    {
        return Refund::lockForUpdate()->findOrFail($id);
    }

    #[Override]
    public function findByProviderRefundIdForUpdate(string $providerRefundId): ?Refund
    {
        return Refund::where('provider_refund_id', $providerRefundId)->lockForUpdate()->first();
    }

    #[Override]
    public function updateStatus(Refund $refund, StatusOrderEnum $status): bool
    {
        return $refund->update(['status' => $status]);
    }

    #[Override]
    public function updateProviderRefundId(Refund $refund, string $providerRefundId): bool
    {
        return $refund->update(['provider_refund_id' => $providerRefundId]);
    }

    #[Override]
    public function updateFailure(Refund $refund, ?string $reason): bool
    {
        return $refund->update([
            'status' => StatusPaymentEnum::FAILED,
            'failure_reason' => $reason,
        ]);
    }

    #[Override]
    public function markAsRefunded(Refund $refund): bool
    {
        return $refund->update([
            'status' => StatusOrderEnum::REFUNDED,
            'refunded_at' => now(),
        ]);
    }

    #[Override]
    public function markAsSucceded(Refund $refund): bool
    {
        return $refund->update([
            'status' => StatusPaymentEnum::SUCCEEDEDD,
            'refunded_at' => now(),
        ]);
    }

    #[Override]
    public function sumSuccededAmount(int $paymentId): float
    {
        return (float) Refund::query()
            ->where('payment_id', $paymentId)
            ->where('status', StatusPaymentEnum::SUCCEEDEDD->value)
            ->sum('amount');
    }

    #[Override]
    public function markFailedIfNotSubmitted(int $refundId): bool
    {
        return Refund::query()
            ->whereKey($refundId)
            ->where('status', StatusPaymentEnum::PENDING->value)
            ->whereNull('provider_refund_id')
            ->update([
                'status' => StatusPaymentEnum::FAILED->value,
            ]) > 0;
    }

    #[Override]
    public function attachTickets(Refund $refund, Collection $tickets): void
    {
        $now = now();

        $records = $tickets->map(fn (Ticket $ticket) => [
            'refund_id' => $refund->id,
            'ticket_id' => $ticket->id,
            'amount' => $ticket->orderItem->unit_price,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        RefundTicket::query()->insert($records);
    }

    #[Override]
    public function getTicketsByRefundId(int $refundId): Collection
    {
        return RefundTicket::where('refund_id', $refundId)->get();
    }

    #[Override]
    public function countPendingByPaymentId(int $paymentId): int
    {
        return Refund::query()
            ->where('payment_id', $paymentId)
            ->where('status', StatusPaymentEnum::PENDING->value)
            ->count();
    }

    #[Override]
    public function sumPendingAndSucceededAmount(int $paymentId): float
    {
        return (float) Refund::query()
            ->where('payment_id', $paymentId)
            ->whereIn('status', [
                StatusPaymentEnum::PENDING->value,
                StatusPaymentEnum::SUCCEEDEDD->value,
            ])
            ->sum('amount');
    }
}
