<?php

namespace App\Jobs;

use App\Enums\StatusPaymentEnum;
use App\Repositories\Interfaces\Order\TicketRepositoryInterface;
use App\Repositories\Interfaces\Payment\PaymentRepositoryInterface;
use App\Repositories\Interfaces\Payment\RefundRepositoryInterface;
use App\Services\Payment\StripePaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class RefundPaymentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    /**
     * Create a new job instance.
     */
    public function __construct(public int $refundId) {}

    /**
     * Execute the job.
     */
    public function handle(
        RefundRepositoryInterface $refundRepository,
        PaymentRepositoryInterface $paymentRepository,
        StripePaymentService $stripePaymentService,
    ): void {
        $refund = $refundRepository->findById($this->refundId);

        if (! $refund) {
            return;
        }

        if ($refund->status !== StatusPaymentEnum::PENDING) {
            return;
        }

        if ($refund->provider_refund_id) {
            return;
        }

        $payment = $paymentRepository->findById($refund->payment_id);

        if (! $payment->provider_payment_id) {
            throw new RuntimeException(
                'Payment does not have a provider payment ID.'
            );
        }

        $stripePaymentService->refund($payment, $refund);
    }

    public function failed(?Throwable $exception = null): void
    {
        $refundRepository = app(RefundRepositoryInterface::class);
        $ticketRepository = app(TicketRepositoryInterface::class);
        $paymentRepository = app(PaymentRepositoryInterface::class);

        DB::transaction(function () use (
            $exception,
            $refundRepository,
            $ticketRepository,
            $paymentRepository
        ) {
            $refund = $refundRepository->findByIdForUpdate($this->refundId);

            if ($refund->status !== StatusPaymentEnum::PENDING || $refund->provider_refund_id) {
                return;
            }

            $ticketIds = $refund->tickets()->pluck('tickets.id')->all();

            $refundRepository->updateFailure($refund, $exception?->getMessage() ?? 'Refund job failed.');

            $ticketRepository->restoreRefundPending($ticketIds);

            $paymentRepository->syncRefundStatus($refund->payment_id);
        });

        if ($exception) {
            report($exception);
        }
    }
}
