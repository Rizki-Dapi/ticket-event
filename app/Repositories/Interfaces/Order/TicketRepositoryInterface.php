<?php

namespace App\Repositories\Interfaces\Order;

use App\Enums\StatusOrderEnum;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface TicketRepositoryInterface
{
    public function findById(int $id): ?Ticket;

    public function findByTicketCode(string $ticketCode): ?Ticket;

    public function getByOrder(Order $order): Collection;

    public function getByUser(User $user): Collection;

    public function getByIdsForUpdate(array $tikcetIds): Collection;

    public function getByIdsForOrderForUpdate(
        int $orderId,
        array $ticketIds,
        StatusOrderEnum $status = StatusOrderEnum::ISSUED,
    ): Collection;

    public function create(array $data): Ticket;

    public function createMany(Order $order, OrderItem $orderItem, array $tickets): Collection;

    public function findByTicketCodeForUpdate(string $ticketCode): Ticket;

    public function findByTicketIdForUpdate(int $TicketId): Ticket;

    public function markAsCheckedIn(Ticket $ticket): bool;

    public function getRefundableByIdsForUpdate(int $orderId, int $userId, array $ticketIds): Collection;

    public function markAsRefunded(array $ticketIds): int;

    public function areAllOrderTicketsRefunded(int $orderId): bool;

    public function markAsRefundPending(array $ticketIds): int;

    public function restoreRefundPending(array $ticketIds): int;
}
