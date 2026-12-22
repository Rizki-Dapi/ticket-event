<?php

namespace App\Repositories\Interfaces\Stock;

interface StockRepositoryInterface
{
    public function reserveStock(int $ticketTypeId, int $quantity): bool;

    public function releaseStock(int $ticketTypeId, int $quantity): bool;

    public function confirmStock(int $ticketTypeId, int $quantity): bool;

    public function restoreSoldStock(int $ticketTypeId, int $quantity): bool;
}
