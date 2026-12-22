<?php

namespace App\Services\Payment;

use App\Enums\StatusOrderEnum;
use App\Enums\StatusPaymentEnum;
use App\Exceptions\OwnerException;
use App\Jobs\RefundPaymentJob;
use App\Models\Refund;
use App\Models\Ticket;
use App\Repositories\Interfaces\Order\OrderRepositoryInterface;
use App\Repositories\Interfaces\Order\TicketRepositoryInterface;
use App\Repositories\Interfaces\Payment\PaymentRepositoryInterface;
use App\Repositories\Interfaces\Payment\RefundRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class RefundService
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly PaymentRepositoryInterface $paymentRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly RefundRepositoryInterface $refundRepository,
        private readonly TicketRepositoryInterface $ticketRepository,
    ) {}

    public function requestRefund(int $paymentId, int $userId, array $ticketIds, string $idempotencyKey, string $reason = 'requested_by_customer'): Refund
    {
        $ticketIds = collect($ticketIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();

        return DB::transaction(function () use (
            $paymentId,
            $userId,
            $ticketIds,
            $idempotencyKey,
            $reason
        ): Refund {
            $payment = $this->paymentRepository->findByIdForUpdate($paymentId);

            if (! $payment) {
                throw new ModelNotFoundException('Payment not found.');
            }

            $order = $this->orderRepository->findByIdWithItemsForUpdate($payment->order_id);

            if ($order->user_id !== $userId) {
                throw new OwnerException(
                    'You do not own this payment.'
                );
            }

            if ($order->status !== StatusOrderEnum::PAID) {
                throw new InvalidArgumentException(
                    'Only paid orders can be refunded.'
                );
            }

            if (! in_array($payment->status, [
                StatusPaymentEnum::SUCCESS,
                StatusPaymentEnum::REFUNDPENDING,
                StatusPaymentEnum::REFUNDFAILED,
            ], true)) {
                throw new InvalidArgumentException(
                    'Payment is not eligible for refund.'
                );
            }

            $existingRefund = $this->refundRepository->findByIdempotencyKey($idempotencyKey);

            if ($existingRefund) {
                $existingTicketIds = $existingRefund->tickets()
                    ->pluck('tickets.id')
                    ->sort()
                    ->values();

                if (
                    $existingRefund->payment_id !== $payment->id ||
                    $existingTicketIds->all() !== $ticketIds->all()
                ) {
                    throw new InvalidArgumentException(
                        'Idempotency key has already been used for another refund request.'
                    );
                }

                return $existingRefund;
            }

            $tickets = $this->ticketRepository->getByIdsForOrderForUpdate($order->id, $ticketIds->all());

            if ($tickets->count() !== $ticketIds->count()) {
                throw new InvalidArgumentException(
                    'Some tickets do not belong to this order or are no longer refundable.'
                );
            }

            $invalidTickets = $tickets->contains(fn (Ticket $ticket) => $ticket->status !== StatusOrderEnum::ISSUED);

            if ($invalidTickets) {
                throw new InvalidArgumentException(
                    'Some tickets are not available for refund.'
                );
            }

            $tickets->loadMissing('orderItem');

            $refundCents = $tickets->sum(
                fn (Ticket $ticket) => $this->toCents($ticket->orderItem->unit_price)
            );

            $allocatedCents = $this->toCents(
                $this->refundRepository->sumPendingAndSucceededAmount($payment->id)
            );

            if (($allocatedCents + $refundCents) > $this->toCents($payment->amount)) {
                throw new InvalidArgumentException(
                    'Refund amount exceeds the remaining payment amount.'
                );
            }

            $refund = $this->refundRepository
                ->createOrFindByIdempotencyKey(
                    $idempotencyKey,
                    [
                        'payment_id' => $payment->id,
                        'amount' => number_format($refundCents / 100, 2, '.', ''),
                        'reason' => $reason,
                        'status' => StatusPaymentEnum::PENDING,
                    ]
                );

            $this->refundRepository->attachTickets($refund, $tickets);

            $updated = $this->ticketRepository->markAsRefundPending($tickets->modelKeys());

            if ($updated !== $tickets->count()) {
                throw new RuntimeException(
                    'Failed to reserve tickets for refund.'
                );
            }

            $this->paymentRepository->updateStatus($payment, StatusPaymentEnum::REFUNDPENDING);

            RefundPaymentJob::dispatch($refund->id)->afterCommit();

            return $refund;
        });
    }

    private function toCents(int|float|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
