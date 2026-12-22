<?php

namespace App\Repositories\Interfaces\Payment;

use App\Enums\StatusPaymentEnum;
use App\Models\Order;
use App\Models\Payment;

interface PaymentRepositoryInterface
{
    public function findById(int $id): ?Payment;

    public function findByOrder(Order $order): ?Payment;

    public function findByProviderRef(string $providerRef): ?Payment;

    public function findByProviderPaymentId(string $providerPaymentId): ?Payment;

    public function findPendingByOrderId(int $orderId): ?Payment;

    public function countByOrderId(int $orderId): int;

    public function getOrderForCheckout(int $orderId): Order;

    public function create(array $data): Payment;

    public function createOrFindCheckOut(string $providerRef, array $data): Payment;

    public function findByIdForUpdate(int $id): Payment;

    public function findByProviderRefForUpdate(string $providerRef): ?Payment;

    public function updateStatus(Payment $payment, StatusPaymentEnum $status): bool;

    public function updateProviderPaymentId(Payment $payment, ?string $providerPaymentId): bool;

    public function updatePaymentUrl(Payment $payment, ?string $paymentUrl): bool;

    public function markAsPaid(Payment $payment): bool;

    public function markRefundPending(Payment $payment): bool;

    public function updateStatusAndProviderPaymentId(Payment $payment, StatusPaymentEnum $status, ?string $providerPaymentId): bool;

    public function markRefundFailedIfPending(int $paymentId): bool;

    public function syncRefundStatus(int $paymentId): void;
}
