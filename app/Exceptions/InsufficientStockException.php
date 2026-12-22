<?php

namespace App\Exceptions;

use App\Models\TicketType;
use Exception;

class InsufficientStockException extends Exception
{
    public function __construct(
        public readonly TicketType $ticketType,
        public readonly int $requestedQuantity,
    ) {
        return parent::__construct("Insufficient stock of {$ticketType->name} tickets.");
    }
}
