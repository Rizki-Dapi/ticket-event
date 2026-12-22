<?php

namespace App\Jobs;

use App\Enums\StatusPaymentEnum;
use App\Repositories\Interfaces\Payment\PaymentRepositoryInterface;
use App\Services\Payment\StripePaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpireCheckoutSessionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $orderId) {}

    /**
     * Execute the job.
     */
    public function handle(PaymentRepositoryInterface $paymentRepo, StripePaymentService $stripeService): void
    {
        $payment = $paymentRepo->findPendingByOrderId($this->orderId);

        if (! $payment || $payment->status !== StatusPaymentEnum::PENDING) {
            return;
        }

        $stripeService->expireCheckout($payment);
    }
}
