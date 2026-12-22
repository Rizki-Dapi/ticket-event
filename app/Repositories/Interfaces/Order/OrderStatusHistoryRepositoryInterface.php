<?php

namespace App\Repositories\Interfaces\Order;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Database\Eloquent\Collection;

interface OrderStatusHistoryRepositoryInterface
{
    public function getByOrder(Order $order): Collection;

    public function getLatestByOrder(Order $order): ?OrderStatusHistory;

    public function create(array $data): OrderStatusHistory;
}
