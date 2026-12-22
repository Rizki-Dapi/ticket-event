<?php

namespace App\Services\Order;

use App\Enums\StatusOrderEnum;
use App\Exceptions\OwnerException;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\Interfaces\Order\TicketRepositoryInterface;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TicketService
{
    public function __construct(private readonly TicketRepositoryInterface $ticketRepository) {}

    public function issueTickets(Order $order): Collection
    {
        return DB::transaction(function () use ($order) {
            $order->loadMissing('items');

            $tickets = collect();

            foreach ($order->items as $orderItem) {
                $ticketData = [];

                for ($i = 0; $i < $orderItem->quantity; $i++) {
                    $ticketData[] = [
                        'ticket_code' => (string) Str::uuid(),
                        'status' => StatusOrderEnum::ISSUED,
                    ];
                }

                $createdTickets = $this->ticketRepository->createMany($order, $orderItem, $ticketData);

                $tickets = $tickets->merge($createdTickets);
            }

            return $tickets;
        });
    }

    public function findById(int $ticketId, User $user): Ticket
    {
        $ticket = $this->ticketRepository->findById($ticketId)
            ?? throw (new ModelNotFoundException)->setModel(Ticket::class, [$ticketId]);

        if ($ticket->user_id !== $user->id) {
            throw new OwnerException(
                'You Cannot see this ticket, because is not your ticket.'
            );
        }

        return $ticket->loadMissing(['order', 'order.user', 'order.event', 'order.items.ticketType', 'event', 'ticketType']);
    }

    public function getByOrder(Order $order, User $user): Collection
    {
        if ($order->user_id !== $user->id) {
            throw new OwnerException(
                'You Cannot see this order, because is not your order.'
            );
        }

        $ticket = $this->ticketRepository->getByOrder($order);

        return $ticket->loadMissing(['order', 'order.user', 'order.event', 'order.items.ticketType', 'event', 'ticketType']);
    }

    public function getByUser(User $user): Collection
    {
        $ticket = $this->ticketRepository->getByUser($user);

        return $ticket->loadMissing(['order', 'order.user', 'order.event', 'order.items.ticketType', 'event', 'ticketType']);
    }

    public function validateTicket(string $ticketCode, User $user): Ticket
    {
        return DB::transaction(function () use ($ticketCode, $user) {
            $ticket = $this->ticketRepository->findByTicketCodeForUpdate($ticketCode);

            if ($ticket->event->created_by !== $user->id) {
                throw new OwnerException(
                    'You cannot check in a ticket for an event that is not yours.'
                );
            }

            if ($ticket->status === StatusOrderEnum::CHECKED_IN) {
                throw new DomainException(
                    'This ticket has already been used.'
                );
            }

            if ($ticket->status !== StatusOrderEnum::ISSUED) {
                throw new DomainException(
                    'This ticket is not valid for check-in.'
                );
            }

            $this->ticketRepository->markAsCheckedIn($ticket);

            return $ticket->refresh();
        });
    }
}
