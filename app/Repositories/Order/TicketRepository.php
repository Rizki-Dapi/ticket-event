<?php

namespace App\Repositories\Order;

use App\Enums\StatusOrderEnum;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\Interfaces\Order\TicketRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Override;

class TicketRepository implements TicketRepositoryInterface
{
    #[Override]
    public function findById(int $id): ?Ticket
    {
        return Ticket::find($id);
    }

    #[Override]
    public function findByTicketCode(string $ticketCode): ?Ticket
    {
        return Ticket::where('ticket_code', $ticketCode)->firstOrFail();
    }

    #[Override]
    public function getByOrder(Order $order): Collection
    {
        return $order->tickets()->get();
    }

    #[Override]
    public function getByIdsForUpdate(array $tikcetIds): Collection
    {
        return Ticket::whereIn('id', $tikcetIds)->lockForUpdate()->get();
    }

    #[Override]
    public function getByUser(User $user): Collection
    {
        return Ticket::query()
            ->where('user_id', $user->id)
            ->with(['event', 'ticketType'])
            ->latest('id')
            ->get();
    }

    #[Override]
    public function getByIdsForOrderForUpdate(int $orderId, array $ticketIds, StatusOrderEnum $status = StatusOrderEnum::ISSUED): Collection
    {
        return Ticket::query()
            ->where('order_id', $orderId)
            ->whereIn('id', $ticketIds)
            ->where('status', $status->value)
            ->lockForUpdate()
            ->get();
    }

    #[Override]
    public function getRefundableByIdsForUpdate(int $orderId, int $userId, array $ticketIds): Collection
    {
        return Ticket::query()
            ->where('order_id', $orderId)
            ->whereIn('id', $ticketIds)
            ->where('status', StatusOrderEnum::ISSUED->value)
            ->whereHas('order', function ($query) use ($userId) {
                $query->where('user_id', $userId);
            })
            ->lockForUpdate()
            ->get();
    }

    #[Override]
    public function create(array $data): Ticket
    {
        return Ticket::create($data);
    }

    #[Override]
    public function createMany(Order $order, OrderItem $orderItem, array $tickets): Collection
    {
        $createdItems = new Collection;

        foreach ($tickets as $ticket) {
            $createdItems->push(
                $orderItem->tickets()->create([
                    ...$ticket,
                    'order_id' => $order->id,
                    'user_id' => $order->user_id,
                    'event_id' => $order->event_id,
                    'ticket_type_id' => $orderItem->ticket_type_id,
                ])
            );
        }

        return $createdItems;
    }

    #[Override]
    public function findByTicketIdForUpdate(int $TicketId): Ticket
    {
        return Ticket::lockForUpdate()->findOrFail($TicketId);
    }

    #[Override]
    public function findByTicketCodeForUpdate(string $ticketCode): Ticket
    {
        return Ticket::where('ticket_code', $ticketCode)->lockForUpdate()->firstOrFail();
    }

    #[Override]
    public function markAsCheckedIn(Ticket $ticket): bool
    {
        return $ticket->update([
            'status' => StatusOrderEnum::CHECKED_IN,
            'checked_in_at' => now(),
        ]);
    }

    #[Override]
    public function markAsRefunded(array $ticketIds): int
    {
        if (empty($ticketIds)) {
            return 0;
        }

        return Ticket::query()
            ->whereIn('id', $ticketIds)
            ->where('status', StatusOrderEnum::REFUNDPENDING->value)
            ->update([
                'status' => StatusOrderEnum::REFUNDED->value,
            ]);
    }

    #[Override]
    public function areAllOrderTicketsRefunded(int $orderId): bool
    {
        return Ticket::query()
            ->where('order_id', $orderId)
            ->where('status', '!=', StatusOrderEnum::REFUNDED->value)
            ->doesntExist();
    }

    #[Override]
    public function markAsRefundPending(array $ticketIds): int
    {
        return Ticket::query()
            ->whereIn('id', $ticketIds)
            ->where('status', StatusOrderEnum::ISSUED->value)
            ->update([
                'status' => StatusOrderEnum::REFUNDPENDING->value,
            ]);
    }

    #[Override]
    public function restoreRefundPending(array $ticketIds): int
    {
        return Ticket::query()
            ->whereIn('id', $ticketIds)
            ->where('status', StatusOrderEnum::REFUNDPENDING->value)
            ->update([
                'status' => StatusOrderEnum::ISSUED->value,
            ]);
    }
}
