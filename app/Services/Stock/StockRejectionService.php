<?php

namespace App\Services\Stock;

use App\Exceptions\OwnerException;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use App\Repositories\Interfaces\Stock\StockRejectionRepositoryInterface;
use Illuminate\Support\Collection;

class StockRejectionService
{
    public function __construct(private readonly StockRejectionRepositoryInterface $stockRejectionRepository) {}

    public function getByTicketType(TicketType $ticketType, User $user): Collection
    {
        if ($ticketType->event->created_by !== $user->id) {
            throw new OwnerException(
                'You cannot access this resouce, because is not belong to you.'
            );
        }

        return $this->stockRejectionRepository->getAggregateByTicketType($ticketType);
    }

    public function getByEvent(Event $event, User $user): Collection
    {
        if ($event->created_by !== $user->id) {
            throw new OwnerException(
                'You cannot access this resouce, because is not belong to you.'
            );
        }

        return $this->stockRejectionRepository->getAggregateByEvent($event);
    }
}
