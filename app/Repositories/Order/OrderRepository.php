<?php

namespace App\Repositories\Order;

use App\Enums\StatusOrderEnum;
use App\Models\Order;
use App\Models\User;
use App\Repositories\Interfaces\Order\OrderRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Override;

class OrderRepository implements OrderRepositoryInterface
{
    #[Override]
    public function findById(int $id): ?Order
    {
        return Order::find($id);
    }

    #[Override]
    public function findByCode(string $orderCode): ?Order
    {
        return Order::where('order_code', $orderCode)->firstOrFail();
    }

    #[Override]
    public function findByUserAndIdempotencyKey(int $userId, string $idempotencyKey): ?Order
    {
        return Order::query()
            ->where('user_id', $userId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    #[Override]
    public function paginateOrderByCustomer(User $user, ?array $status = null, int $perPage = 10): LengthAwarePaginator
    {
        return Order::query()
            ->with('event')
            ->where('user_id', $user->id)
            ->when(
                $status,
                fn ($query, $status) => $query->whereIn('status', $status)
            )
            ->latest()
            ->paginate($perPage);
    }

    #[Override]
    public function paginateOrderByAdmin(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return Order::query()
            ->with(['event', 'user'])
            ->when(
                $filters['search'] ?? null,
                fn ($query, $search) => $query->whereHas(
                    'event',
                    fn ($query) => $query->where('name', 'ILIKE', "%{$search}%")
                )
            )
            ->when(
                $filters['user'] ?? null,
                fn ($query, $name) => $query->whereHas(
                    'user',
                    fn ($query) => $query->where('name', 'ILIKE', "%{$name}%")
                )
            )
            ->when(
                $filters['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status)
            )
            ->latest()
            ->paginate($perPage);
    }

    #[Override]
    public function getExpiredPendingOrders(int $limit = 100)
    {
        return Order::query()
            ->where('status', StatusOrderEnum::PENDING)
            ->where('expires_at', '<=', now())
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();
    }

    #[Override]
    public function create(array $data): Order
    {
        return Order::create($data);
    }

    #[Override]
    public function findByIdForUpdate(int $id): Order
    {
        return Order::lockForUpdate()->findOrFail($id);
    }

    #[Override]
    public function findByCodeForUpdate(string $ordeCode): Order
    {
        return Order::where('order_code', $ordeCode)
            ->lockForUpdate()
            ->firstOrFail();
    }

    #[Override]
    public function findByIdWithItemsForUpdate(int $id): Order
    {
        return Order::query()
            ->with('items')
            ->lockForUpdate()
            ->findOrFail($id);
    }

    #[Override]
    public function updateStatus(Order $order, StatusOrderEnum $status): bool
    {
        return $order->update(['status' => $status]);
    }

    #[Override]
    public function updateStatusAndPaidAt(Order $order): bool
    {
        return $order->update([
            'status' => StatusOrderEnum::PAID,
            'paid_at' => now(),
        ]);
    }

    #[Override]
    public function updateCancelReason(Order $order, string $reason): bool
    {
        return $order->update(['cancel_reason' => $reason]);
    }

    #[Override]
    public function updateStatusToRefunded(Order $order): bool
    {
        return $order->update(['status' => StatusOrderEnum::REFUNDED]);
    }
}
