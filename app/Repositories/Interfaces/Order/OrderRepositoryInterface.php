<?php

namespace App\Repositories\Interfaces\Order;

use App\Enums\StatusOrderEnum;
use App\Models\Order;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

interface OrderRepositoryInterface
{
    public function findById(int $id): ?Order;

    public function findByCode(string $orderCode): ?Order;

    public function findByUserAndIdempotencyKey(int $userId, string $idempotencyKey): ?Order;

    public function paginateOrderByCustomer(User $user, ?array $status = null, int $perPage = 10): LengthAwarePaginator;

    public function paginateOrderByAdmin(array $filters, int $perPage = 10): LengthAwarePaginator;

    public function getExpiredPendingOrders(int $limit = 100);

    public function create(array $data): Order;

    public function findByIdForUpdate(int $id): Order;

    public function findByCodeForUpdate(string $ordeCode): Order;

    public function findByIdWithItemsForUpdate(int $id): Order;

    public function updateStatus(Order $order, StatusOrderEnum $status): bool;

    public function updateStatusAndPaidAt(Order $order): bool;

    public function updateCancelReason(Order $order, string $reason): bool;

    public function updateStatusToRefunded(Order $order): bool;
}
