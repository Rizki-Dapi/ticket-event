<?php

namespace App\Repositories\Interfaces\Stock;

use App\Models\Event;
use App\Models\StockRejection;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

interface StockRejectionRepositoryInterface
{
    public function getByTicketType(TicketType $ticketType): Collection;

    public function getByEvent(Event $event): Collection;

    public function getAggregateByTicketType(TicketType $ticketType): SupportCollection;

    public function getAggregateByEvent(Event $event): SupportCollection;

    public function create(array $data): StockRejection;
}
