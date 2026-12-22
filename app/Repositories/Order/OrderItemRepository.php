<?php

namespace App\Repositories\Order;

use App\Models\Order;
use App\Models\OrderItem;
use App\Repositories\Interfaces\Order\OrderItemRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Override;

class OrderItemRepository implements OrderItemRepositoryInterface
{
    #[Override]
    public function findById(int $id): ?OrderItem
    {
        return OrderItem::find($id);
    }

    #[Override]
    public function getByOrder(Order $order): Collection
    {
        return $order->items()->get();
    }

    #[Override]
    public function createMany(Order $order, array $items): Collection
    {
        $orderItems = new Collection;

        foreach ($items as $item) {
            $orderItems->push(
                $order->items()->create($item)
            );
        }

        return $orderItems;
    }
}
