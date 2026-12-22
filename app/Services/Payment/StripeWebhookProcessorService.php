<?php

namespace App\Services\Payment;

use App\Enums\StatusOrderEnum;
use App\Enums\StatusPaymentEnum;
use App\Jobs\RefundPaymentJob;
use App\Models\Order;
use App\Models\Payment;
use App\Repositories\Interfaces\Order\OrderRepositoryInterface;
use App\Repositories\Interfaces\Order\OrderStatusHistoryRepositoryInterface;
use App\Repositories\Interfaces\Order\TicketRepositoryInterface;
use App\Repositories\Interfaces\Payment\PaymentRepositoryInterface;
use App\Repositories\Interfaces\Payment\PaymentWebhookRepositoryInterface;
use App\Repositories\Interfaces\Payment\RefundRepositoryInterface;
use App\Repositories\Interfaces\Stock\StockRepositoryInterface;
use App\Services\Order\TicketService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class StripeWebhookProcessorService
{
    public function __construct(
        private readonly PaymentRepositoryInterface $paymentRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderStatusHistoryRepositoryInterface $orderStatusHistoryRepository,
        private readonly RefundRepositoryInterface $refundRepository,
        private readonly PaymentWebhookRepositoryInterface $paymentWebhookRepository,
        private readonly StockRepositoryInterface $stockRepository,
        private readonly TicketService $ticketService,
        private readonly TicketRepositoryInterface $ticketRepository,
    ) {}

    public function handle(array $event): void
    {
        DB::transaction(function () use ($event) {
            $eventId = $event['id'] ?? null;
            $eventType = $event['type'] ?? null;

            if (! $eventId || ! $eventType) {
                throw new RuntimeException(
                    'Invalid Stripe webhook event.'
                );
            }

            $isNew = $this->paymentWebhookRepository->recordIfNew($event);

            if (! $isNew) {
                return;
            }

            $object = $event['data']['object'] ?? [];

            match ($eventType) {
                'checkout.session.completed' => $this->onSessionCompleted($object),

                'checkout.session.async_payment_succeeded' => $this->onPaid($object),

                'checkout.session.async_payment_failed' => $this->markPayment(
                    $object,
                    StatusPaymentEnum::FAILED
                ),

                'checkout.session.expired' => $this->markPayment(
                    $object,
                    StatusPaymentEnum::EXPIRED
                ),

                'refund.updated',
                'refund.failed' => $this->onRefundUpdated($object),

                default => null,
            };

            $this->paymentWebhookRepository->markProcessed($eventId);
        });
    }

    private function onSessionCompleted(array $session): void
    {
        if (($session['payment_status'] ?? null) === 'paid') {
            $this->onPaid($session);

            return;
        }

        $payment = $this->findPayment($session['id'] ?? '');

        if (! $payment) {
            return;
        }

        if (! $payment->provider_payment_id) {
            $this->paymentRepository->updateProviderPaymentId(
                $payment,
                $session['payment_intent'] ?? null,
            );
        }
    }

    private function onPaid(array $session): void
    {
        $payment = $this->findPayment($session['id'] ?? '');

        if (! $payment) {
            return;
        }

        if (! $payment->provider_payment_id) {
            $this->paymentRepository->updateProviderPaymentId(
                $payment,
                $session['payment_intent'] ?? null,
            );
        }

        if ($payment->status !== StatusPaymentEnum::PENDING) {
            return;
        }

        $order = $this->orderRepository->findByIdWithItemsForUpdate($payment->order_id);

        $confirmed = match ($order->status) {
            StatusOrderEnum::PENDING => $this->commitPending($order),
            StatusOrderEnum::EXPIRED => $this->commitLate($order),
            default => false,
        };

        if ($confirmed) {
            $this->confirm($order, $payment);

            return;
        }

        $this->holdForRefund($order, $payment);
    }

    private function commitPending(Order $order): bool
    {
        foreach ($order->items as $item) {
            if (! $this->stockRepository->confirmStock(
                $item->ticket_type_id,
                $item->quantity,
            )) {
                throw new RuntimeException(
                    "Failed to confirm order stock {$order->order_code}."
                );
            }
        }

        return true;
    }

    private function commitLate(Order $order): bool
    {
        $reserved = [];

        foreach ($order->items as $item) {
            if (! $this->stockRepository->reserveStock(
                $item->ticket_type_id,
                $item->quantity,
            )) {
                foreach ($reserved as $entry) {
                    if (! $this->stockRepository->releaseStock(
                        $entry['ticket_type_id'],
                        $entry['quantity'],
                    )) {
                        throw new RuntimeException(
                            'Failed to release the reservation upon late payment.'
                        );
                    }
                }

                return false;
            }

            $reserved[] = [
                'ticket_type_id' => $item->ticket_type_id,
                'quantity' => $item->quantity,
            ];
        }

        foreach ($reserved as $entry) {
            if (! $this->stockRepository->confirmStock(
                $entry['ticket_type_id'],
                $entry['quantity'],
            )) {
                throw new RuntimeException(
                    "Failed to confirm order stock {$order->order_code}."
                );
            }
        }

        return true;
    }

    private function confirm(Order $order, Payment $payment): void
    {
        $from = $order->status;

        $this->orderRepository->updateStatusAndPaidAt($order);

        $this->paymentRepository->markAsPaid($payment);

        $this->orderStatusHistoryRepository->create([
            'order_id' => $order->id,
            'from_status' => $from->value,
            'to_status' => StatusOrderEnum::PAID->value,
            'reason' => $from === StatusOrderEnum::EXPIRED
                ? 'late_payment'
                : 'payment_confirmed',
        ]);

        $this->ticketService->issueTickets($order);
    }

    private function holdForRefund(Order $order, Payment $payment): void
    {
        $reason = match ($order->status) {
            StatusOrderEnum::EXPIRED => 'late_payment_no_stock',
            StatusOrderEnum::PAID => 'duplicate_payment',
            default => 'payment_on_'.$order->status->value.'_order',
        };

        $this->paymentRepository->markRefundPending($payment);

        $refund = $this->refundRepository->createOrFindByIdempotencyKey(
            'refund-payment-'.$payment->id.'-late-payment',
            [
                'payment_id' => $payment->id,
                'provider' => 'stripe',
                'amount' => $payment->amount,
                'status' => StatusPaymentEnum::PENDING,
                'reason' => $reason,
            ]
        );

        RefundPaymentJob::dispatch($refund->id)->afterCommit();
    }

    private function markPayment(array $session, StatusPaymentEnum $status): void
    {
        $payment = $this->findPayment($session['id'] ?? '');

        if ($payment && $payment->status === StatusPaymentEnum::PENDING) {
            $this->paymentRepository->updateStatus($payment, $status);
        }
    }

    private function onRefundUpdated(array $stripeRefund): void
    {
        $providerRefundId = $stripeRefund['id'] ?? null;
        $metadataRefundId = $stripeRefund['metadata']['refund_id'] ?? null;
        $metadataPaymentId = $stripeRefund['metadata']['payment_id'] ?? null;
        $stripeStatus = $stripeRefund['status'] ?? null;

        if (! $providerRefundId || ! $metadataRefundId || ! $metadataPaymentId) {
            Log::info('Ignoring Stripe refund without application metadata.', [
                'stripe_refund_id' => $providerRefundId,
            ]);

            return;
        }

        $existingRefund = $this->refundRepository->findById((int) $metadataRefundId);

        if (! $existingRefund || (int) $existingRefund->payment_id !== (int) $metadataPaymentId) {
            Log::warning('Ignoring Stripe refund that does not match a local refund.', [
                'stripe_refund_id' => $providerRefundId,
                'metadata_refund_id' => $metadataRefundId,
            ]);

            return;
        }

        $payment = $this->paymentRepository->findByIdForUpdate($existingRefund->payment_id);

        $refund = $this->refundRepository->findByIdForUpdate($existingRefund->id);

        if ((int) $refund->payment_id !== (int) $payment->id) {
            throw new RuntimeException('Refund payment relationship mismatch.');
        }

        if (
            $refund->provider_refund_id !== null &&
            $refund->provider_refund_id !== $providerRefundId
        ) {
            throw new RuntimeException('Stripe refund ID mismatch.');
        }

        if ($refund->provider_refund_id === null) {
            $this->refundRepository->updateProviderRefundId($refund, $providerRefundId);
        }

        if ($refund->status !== StatusPaymentEnum::PENDING) {
            return;
        }

        if (in_array($stripeStatus, ['failed', 'canceled'], true)) {
            $this->refundRepository->updateFailure(
                $refund,
                $stripeRefund['reason'] ?? $stripeStatus
            );

            $failedTicketIds = $this->refundRepository->getTicketsByRefundId($refund->id)->pluck('ticket_id')->all();
            if ($failedTicketIds !== []) {
                $this->ticketRepository->restoreRefundPending($failedTicketIds);
            }

            $this->syncPaymentRefundStatus($payment);

            return;
        }

        if ($stripeStatus !== 'succeeded') {
            return;
        }

        $tickets = $this->refundRepository->getTicketsByRefundId($refund->id);

        if ($tickets->isNotEmpty()) {
            $order = $this->orderRepository->findByIdWithItemsForUpdate($payment->order_id);

            if (! $order) {
                throw new RuntimeException('Order not found.');
            }

            if ($order->status !== StatusOrderEnum::PAID) {
                throw new DomainException(
                    'Order is not eligible for ticket refund.'
                );
            }

            $ticketIds = $tickets->pluck('ticket_id')->all();

            $lockedTickets = $this->ticketRepository->getByIdsForOrderForUpdate(
                $order->id,
                $ticketIds,
                StatusOrderEnum::REFUNDPENDING,
            );

            if ($lockedTickets->count() !== count($ticketIds)) {
                throw new DomainException(
                    'Some tickets are invalid or already processed.'
                );
            }

            $updated = $this->ticketRepository->markAsRefunded($ticketIds);

            if ($updated !== count($ticketIds)) {
                throw new RuntimeException(
                    'Failed to update refunded tickets.'
                );
            }

            $quantities = $lockedTickets
                ->groupBy('ticket_type_id')
                ->map(fn ($group) => $group->count());

            foreach ($quantities as $ticketTypeId => $quantity) {
                $restored = $this->stockRepository->restoreSoldStock(
                    (int) $ticketTypeId,
                    $quantity
                );

                if (! $restored) {
                    throw new RuntimeException(
                        'Failed to restore ticket stock.'
                    );
                }
            }

            if ($this->ticketRepository->areAllOrderTicketsRefunded($order->id)) {
                $fromStatus = $order->status;
                $this->orderRepository->updateStatusToRefunded($order);

                $this->orderStatusHistoryRepository->create([
                    'order_id' => $order->id,
                    'from_status' => $fromStatus->value,
                    'to_status' => StatusOrderEnum::REFUNDED->value,
                    'reason' => 'all_tickets_refunded',
                ]);
            }
        }

        $this->refundRepository->markAsSucceded($refund);

        $this->syncPaymentRefundStatus($payment);
    }

    private function syncPaymentRefundStatus(Payment $payment): void
    {
        $succeededAmount = $this->refundRepository->sumSuccededAmount($payment->id);

        $pendingCount = $this->refundRepository->countPendingByPaymentId($payment->id);

        $totalCents = (int) round(((float) $payment->amount) * 100);
        $refundedCents = (int) round($succeededAmount * 100);

        if ($refundedCents >= $totalCents) {
            $status = StatusPaymentEnum::REFUNDED;
        } elseif ($pendingCount > 0) {
            $status = StatusPaymentEnum::REFUNDPENDING;
        } elseif ($refundedCents > 0) {
            $status = StatusPaymentEnum::SUCCESS;
        } else {
            $status = StatusPaymentEnum::REFUNDFAILED;
        }

        if ($payment->status !== $status) {
            $this->paymentRepository->updateStatus($payment, $status);
        }
    }

    private function findPayment(string $sessionId): ?Payment
    {
        if ($sessionId === '') {
            return null;
        }

        $payment = $this->paymentRepository->findByProviderRef($sessionId);

        if (! $payment) {
            Log::info('Ignoring Stripe webhook for an unknown checkout session.', [
                'session_id' => $sessionId,
            ]);
        }

        return $payment;
    }
}
