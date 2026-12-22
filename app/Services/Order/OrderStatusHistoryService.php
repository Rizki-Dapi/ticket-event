<?php

namespace App\Services\Order;

use App\Exceptions\OwnerException;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Repositories\Interfaces\Order\OrderStatusHistoryRepositoryInterface;
use Illuminate\Support\Collection;

class OrderStatusHistoryService
{
    public function __construct(private readonly OrderStatusHistoryRepositoryInterface $orderStatusHistoryRepository) {}

    public function getByOrders(Order $order, User $user): Collection
    {
        if ($order->user_id !== $user->id) {
            throw new OwnerException(
                'You cannot see an order that does not belong to you.'
            );
        }

        $orderHistory = $this->orderStatusHistoryRepository->getByOrder($order);

        return $orderHistory->load(['order.user']);
    }

    public function getLatesByOrders(Order $order, User $user): OrderStatusHistory
    {
        if ($order->user_id !== $user->id) {
            throw new OwnerException(
                'You cannot cancel an order that does not belong to you.'
            );
        }

        $orderHistory = $this->orderStatusHistoryRepository->getLatestByOrder($order);

        return $orderHistory->load(['order.user']);
    }
}
