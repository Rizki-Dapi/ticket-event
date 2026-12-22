<?php

namespace App\Services\Order;

use App\Exceptions\OwnerException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Repositories\Interfaces\Order\OrderItemRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

class OrderItemService
{
    public function __construct(private readonly OrderItemRepositoryInterface $orderItemRepository) {}

    public function findById(int $orderItemId, User $user): OrderItem
    {
        $orderItem = $this->orderItemRepository->findById($orderItemId)
            ?? throw (new ModelNotFoundException)->setModel(OrderItem::class, [$orderItemId]);

        if ($orderItem->order->user_id !== $user->id) {
            throw new OwnerException(
                'You Cannot see this order, because is not your order.'
            );
        }

        return $orderItem->load(['order.user', 'ticketType']);
    }

    public function getByOrders(Order $order, User $user): Collection
    {
        if ($order->user_id !== $user->id) {
            throw new OwnerException(
                'You Cannot see this order, because is not your order.'
            );
        }

        $orderItem = $this->orderItemRepository->getByOrder($order);

        return $orderItem->load('ticketType');
    }
}
