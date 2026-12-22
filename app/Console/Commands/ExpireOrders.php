<?php

namespace App\Console\Commands;

use App\Enums\StatusOrderEnum;
use App\Jobs\ExpireCheckoutSessionJob;
use App\Repositories\Interfaces\Order\OrderRepositoryInterface;
use App\Repositories\Interfaces\Order\OrderStatusHistoryRepositoryInterface;
use App\Repositories\Interfaces\Stock\StockRepositoryInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

#[Signature('orders:expire')]
#[Description('Mark pending orders past the deadline as expired and release stock.')]
class ExpireOrders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(
        OrderRepositoryInterface $orderRepository,
        OrderStatusHistoryRepositoryInterface $historyRepository,
        StockRepositoryInterface $stockRepository,
    ): int {
        $count = 0;
        $failed = 0;

        $orderIds = $orderRepository->getExpiredPendingOrders(100)->pluck('id');

        foreach ($orderIds as $orderId) {
            try {
                $expired = DB::transaction(function () use (
                    $orderId,
                    $orderRepository,
                    $historyRepository,
                    $stockRepository,
                ): bool {
                    $order = $orderRepository->findByIdWithItemsForUpdate($orderId);

                    if (! $order || $order->status !== StatusOrderEnum::PENDING || $order->expires_at->isFuture()) {
                        return false;
                    }

                    foreach ($order->items as $item) {
                        $released = $stockRepository->releaseStock($item->ticket_type_id, $item->quantity);

                        if (! $released) {
                            throw new RuntimeException(
                                "Failed to release stock for order {$order->order_code}."
                            );
                        }
                    }

                    $orderRepository->updateStatus($order, StatusOrderEnum::EXPIRED);

                    $historyRepository->create([
                        'order_id' => $order->id,
                        'from_status' => StatusOrderEnum::PENDING->value,
                        'to_status' => StatusOrderEnum::EXPIRED->value,
                        'reason' => 'payment_timeout',
                    ]);

                    ExpireCheckoutSessionJob::dispatch($order->id)->afterCommit();

                    return true;
                });

                if ($expired) {
                    $count++;
                }
            } catch (\Throwable $exception) {
                $failed++;

                report($exception);

                $this->error(
                    "Failed to expire order ID {$orderId}: {$exception->getMessage()}"
                );
            }
        }

        $this->info("{$count} order expired.");

        if ($failed > 0) {
            $this->warn("{$failed} order failed to expire.");
        }

        return self::SUCCESS;
    }
}
