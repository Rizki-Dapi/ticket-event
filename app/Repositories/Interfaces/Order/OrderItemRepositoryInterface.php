<?php

namespace App\Repositories\Interfaces\Order;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Collection;

interface OrderItemRepositoryInterface
{
    public function findById(int $id): ?OrderItem;

    public function createMany(Order $order, array $items): Collection;

    public function getByOrder(Order $order): Collection;
}
