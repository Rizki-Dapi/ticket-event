<?php

namespace App\Repositories\Order;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Repositories\Interfaces\Order\OrderStatusHistoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Override;

class OrderStatusHistoryRepository implements OrderStatusHistoryRepositoryInterface
{
    #[Override]
    public function getByOrder(Order $order): Collection
    {
        return $order->statusHistories()
            ->orderBy('created_at')
            ->get();
    }

    #[Override]
    public function getLatestByOrder(Order $order): ?OrderStatusHistory
    {
        return $order->statusHistories()
            ->latest('created_at')
            ->first();
    }

    #[Override]
    public function create(array $data): OrderStatusHistory
    {
        return OrderStatusHistory::create($data);
    }
}
