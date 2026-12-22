<?php

namespace App\Repositories\Payment;

use App\Enums\StatusPaymentEnum;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Repositories\Interfaces\Payment\PaymentRepositoryInterface;
use Override;

class PaymentRepository implements PaymentRepositoryInterface
{
    #[Override]
    public function findById(int $id): ?Payment
    {
        return Payment::find($id);
    }

    #[Override]
    public function findByOrder(Order $order): ?Payment
    {
        return Payment::where('order_id', $order->id)
            ->latest('id')
            ->first();
    }

    #[Override]
    public function findByProviderRef(string $providerRef): ?Payment
    {
        return Payment::where('provider_ref', $providerRef)->first();
    }

    #[Override]
    public function findByProviderPaymentId(string $providerPaymentId): ?Payment
    {
        return Payment::where('provider_payment_id', $providerPaymentId)->first();
    }

    #[Override]
    public function findPendingByOrderId(int $orderId): ?Payment
    {
        return Payment::query()
            ->where('order_id', $orderId)
            ->where('status', StatusPaymentEnum::PENDING)
            ->latest('id')
            ->first();
    }

    #[Override]
    public function countByOrderId(int $orderId): int
    {
        return Payment::where('order_id', $orderId)->count();
    }

    #[Override]
    public function create(array $data): Payment
    {
        return Payment::create($data);
    }

    #[Override]
    public function createOrFindCheckOut(string $providerRef, array $data): Payment
    {
        return Payment::createOrFirst(
            [
                'provider' => 'stripe',
                'provider_ref' => $providerRef,
            ],
            $data
        );
    }

    #[Override]
    public function getOrderForCheckout(int $orderId): Order
    {
        return Order::query()
            ->with([
                'user',
                'event',
                'items.ticketType',
            ])
            ->findOrFail($orderId);
    }

    #[Override]
    public function findByIdForUpdate(int $id): Payment
    {
        return Payment::lockForUpdate()->findOrFail($id);
    }

    #[Override]
    public function findByProviderRefForUpdate(string $providerRef): ?Payment
    {
        return Payment::where('provider_ref', $providerRef)->lockForUpdate()->first();
    }

    #[Override]
    public function updateStatus(Payment $payment, StatusPaymentEnum $status): bool
    {
        return $payment->update(['status' => $status]);
    }

    #[Override]
    public function updateProviderPaymentId(Payment $payment, ?string $providerPaymentId): bool
    {
        return $payment->update(['provider_payment_id' => $providerPaymentId]);
    }

    #[Override]
    public function updatePaymentUrl(Payment $payment, ?string $paymentUrl): bool
    {
        return $payment->update(['payment_url' => $paymentUrl]);
    }

    #[Override]
    public function markAsPaid(Payment $payment): bool
    {
        return $payment->update([
            'status' => StatusPaymentEnum::SUCCESS,
            'paid_at' => now(),
        ]);
    }

    #[Override]
    public function markRefundPending(Payment $payment): bool
    {
        return $payment->update([
            'status' => StatusPaymentEnum::REFUNDPENDING,
            'paid_at' => $payment->paid_at ?? now(),
        ]);
    }

    #[Override]
    public function updateStatusAndProviderPaymentId(Payment $payment, StatusPaymentEnum $status, ?string $providerPaymentId): bool
    {
        return $payment->update([
            'status' => $status,
            'provider_payment_id' => $providerPaymentId,
        ]);
    }

    #[Override]
    public function markRefundFailedIfPending(int $paymentId): bool
    {
        return Refund::query()
            ->where('payment_id', $paymentId)
            ->where('status', StatusPaymentEnum::PENDING->value)
            ->update(['status' => StatusPaymentEnum::FAILED->value]) > 0;
    }

    #[Override]
    public function syncRefundStatus(int $paymentId): void
    {
        $payment = Payment::query()
            ->whereKey($paymentId)
            ->lockForUpdate()
            ->firstOrFail();

        $successfulAmount = Refund::query()
            ->where('payment_id', $paymentId)
            ->where('status', StatusPaymentEnum::SUCCEEDEDD->value)
            ->sum('amount');

        $hasPendingRefund = Refund::query()
            ->where('payment_id', $paymentId)
            ->where('status', StatusPaymentEnum::PENDING->value)
            ->exists();

        $hasFailedRefund = Refund::query()
            ->where('payment_id', $paymentId)
            ->where('status', StatusPaymentEnum::FAILED->value)
            ->exists();

        if (round((float) $successfulAmount, 2) >= round((float) $payment->amount, 2)) {
            $status = StatusPaymentEnum::REFUNDED;
        } elseif ($hasPendingRefund) {
            $status = StatusPaymentEnum::REFUNDPENDING;
        } elseif ($successfulAmount > 0) {
            $status = StatusPaymentEnum::SUCCESS;
        } elseif ($hasFailedRefund) {
            $status = StatusPaymentEnum::REFUNDFAILED;
        } else {
            $status = StatusPaymentEnum::SUCCESS;
        }

        $payment->update([
            'status' => $status,
        ]);
    }
}
