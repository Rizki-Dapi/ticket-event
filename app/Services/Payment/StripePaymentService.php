<?php

namespace App\Services\Payment;

use App\Enums\StatusOrderEnum;
use App\Enums\StatusPaymentEnum;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Repositories\Interfaces\Payment\PaymentRepositoryInterface;
use App\Repositories\Interfaces\Payment\RefundRepositoryInterface;
use DomainException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Laravel\Cashier\Cashier;
use RuntimeException;
use Stripe\Exception\InvalidRequestException;

class StripePaymentService
{
    private const MIN_SESSION_MINUTES = 30;

    public function __construct(
        private readonly PaymentRepositoryInterface $paymentRepository,
        private readonly RefundRepositoryInterface $refundRepository,
    ) {}

    /**
     * Kepemilikan dicek lewat policy (403) sebelum order disentuh,
     * sehingga payment_url milik orang lain tidak pernah dikembalikan.
     */
    public function createCheckout(User $user, Order $order): Payment
    {
        Gate::forUser($user)->authorize('checkout', $order);

        $order = $this->paymentRepository->getOrderForCheckout($order->id);

        if ($order->status !== StatusOrderEnum::PENDING) {
            throw new DomainException(
                'Only pending orders can proceed to checkout.'
            );
        }

        if ($order->expires_at->isPast()) {
            throw new DomainException(
                'Order has expired.'
            );
        }

        $payment = $this->paymentRepository->findPendingByOrderId($order->id);

        // Jumlah payment sebelumnya menjadi nomor percobaan pada idempotency key.
        $attempt = $this->paymentRepository->countByOrderId($order->id);

        // Reuse an existing Stripe Checkout Session if it is still open.
        if ($payment && $payment->provider_ref) {
            $session = Cashier::stripe()->checkout->sessions->retrieve(
                $payment->provider_ref
            );

            if ($session->status === 'complete') {
                throw new DomainException(
                    'Checkout session has already been completed.'
                );
            }

            if ($session->status === 'open' && $session->url) {
                return $payment;
            }

            // Session sudah kedaluwarsa: tutup payment lama agar tidak dikembalikan lagi.
            $this->paymentRepository->updateStatus($payment, StatusPaymentEnum::EXPIRED);
        }

        $expiresAt = max(
            $order->expires_at,
            now()->addMinutes(30)
        );

        $session = Cashier::stripe()->checkout->sessions->create(
            [
                'mode' => 'payment',
                'customer' => $order->user->createOrGetStripeCustomer()->id,
                'client_reference_id' => $order->order_code,

                'line_items' => $order->items->map(fn ($item) => [
                    'quantity' => $item->quantity,
                    'price_data' => [
                        'currency' => config('cashier.currency', 'usd'),
                        'unit_amount' => $this->toStripeAmount($item->unit_price),
                        'product_data' => [
                            'name' => $item->ticketType->name,
                        ],
                    ],
                ])->values()->all(),

                'metadata' => [
                    'order_id' => $order->id,
                    'order_code' => $order->order_code,
                ],

                'payment_intent_data' => [
                    'metadata' => [
                        'order_id' => $order->id,
                        'order_code' => $order->order_code,
                    ],
                ],

                'expires_at' => $expiresAt->timestamp,

                'success_url' => config('app.frontend_url').'/payment/success?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => config('app.frontend_url').'/payment/cancel',
            ],
            [
                'idempotency_key' => 'checkout-order-'.$order->id.'-'.$attempt,
            ]
        );

        return $this->paymentRepository->createOrFindCheckout(
            $session->id,
            [
                'order_id' => $order->id,
                'amount' => $order->total_amount,
                'currency' => config('cashier.currency', 'usd'),
                'status' => StatusPaymentEnum::PENDING,
                'payment_url' => $session->url,
            ]
        );
    }

    public function expireCheckout(Payment $payment): void
    {
        try {
            Cashier::stripe()
                ->checkout->sessions
                ->expire($payment->provider_ref);
        } catch (InvalidRequestException $e) {
            report($e);
        }
    }

    public function refund(Payment $payment, Refund $refund): Refund
    {
        if ($refund->payment_id !== $payment->id) {
            throw new RuntimeException(
                'Refund does not belong to the specified payment.'
            );
        }

        if (! $payment->provider_payment_id) {
            throw new RuntimeException(
                'Payment does not have a provider payment ID.'
            );
        }

        if ($refund->provider_refund_id) {
            return $refund;
        }

        if ($refund->amount <= 0) {
            throw new RuntimeException(
                'Refund amount must be greater than zero.'
            );
        }

        $stripeRefund = Cashier::stripe()->refunds->create(
            [
                'payment_intent' => $payment->provider_payment_id,
                'amount' => $this->toStripeAmount($refund->amount),
                'metadata' => [
                    'payment_id' => (string) $payment->id,
                    'refund_id' => (string) $refund->id,
                    'reason' => $refund->reason ?? 'requested_by_customer',
                ],
            ],
            [
                'idempotency_key' => $refund->idempotency_key,
            ]
        );

        $this->refundRepository->updateProviderRefundId($refund, $stripeRefund->id);

        return $refund->refresh();
    }

    private function toStripeAmount(int|float|string $amount): int
    {
        if (! is_numeric($amount)) {
            throw new InvalidArgumentException(
                'The transaction amount must be a number.',
            );
        }

        $amount = (float) $amount;

        if (! is_finite($amount) || $amount < 0) {
            throw new InvalidArgumentException(
                'Transaction amount is invalid.',
            );
        }

        $minorAmount = $amount * 100;

        if (abs($minorAmount - round($minorAmount)) > 0.000001) {
            throw new InvalidArgumentException(
                'The amount includes denominations that are not supported.',
            );
        }

        return (int) round($minorAmount);
    }
}
