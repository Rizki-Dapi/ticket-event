<?php

namespace App\Repositories\Interfaces\Payment;

use App\Enums\StatusOrderEnum;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Support\Collection;

interface RefundRepositoryInterface
{
    public function findById(int $id): ?Refund;

    public function findByPayment(Payment $payment): ?Refund;

    public function findByProviderRefundId(string $providerRefundId): ?Refund;

    public function findByIdempotencyKey(string $idempotencyKey): ?Refund;

    public function create(array $data): Refund;

    public function createOrFindByIdempotencyKey(string $key, array $data): Refund;

    public function findByIdForUpdate(int $id): Refund;

    public function findByProviderRefundIdForUpdate(string $providerRefundId): ?Refund;

    public function updateStatus(Refund $refund, StatusOrderEnum $status): bool;

    public function updateProviderRefundId(Refund $refund, string $providerRefundId): bool;

    public function updateFailure(Refund $refund, ?string $reason): bool;

    public function markAsRefunded(Refund $refund): bool;

    public function markAsSucceded(Refund $refund): bool;

    public function sumSuccededAmount(int $paymentId): float;

    public function markFailedIfNotSubmitted(int $refundId): bool;

    public function attachTickets(Refund $refund, Collection $tickets): void;

    public function getTicketsByRefundId(int $refundId): Collection;

    public function countPendingByPaymentId(int $paymentId): int;

    public function sumPendingAndSucceededAmount(int $paymentId): float;
}
