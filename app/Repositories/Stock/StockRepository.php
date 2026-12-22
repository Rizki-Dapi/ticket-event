<?php

namespace App\Repositories\Stock;

use App\Repositories\Interfaces\Stock\StockRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Override;

class StockRepository implements StockRepositoryInterface
{
    #[Override]
    public function reserveStock(int $ticketTypeId, int $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $affected = DB::table('ticket_types')
            ->where('id', $ticketTypeId)
            ->whereRaw(
                '(quota - reserved - sold) >= ?',
                [$quantity]
            )
            ->increment('reserved', $quantity);

        return $affected > 0;
    }

    #[Override]
    public function releaseStock(int $ticketTypeId, int $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $affected = DB::table('ticket_types')
            ->where('id', $ticketTypeId)
            ->where('reserved', '>=', $quantity)
            ->decrement('reserved', $quantity);

        return $affected > 0;
    }

    #[Override]
    public function confirmStock(int $ticketTypeId, int $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $affected = DB::update(
            <<<'SQL'
                UPDATE ticket_types
                SET reserved = reserved - ?,
                    sold = sold + ?
                WHERE id = ?
                    AND reserved >= ?
            SQL,
            [
                $quantity,
                $quantity,
                $ticketTypeId,
                $quantity,
            ]
        );

        return $affected > 0;
    }

    #[Override]
    public function restoreSoldStock(int $ticketTypeId, int $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $affected = DB::table('ticket_types')
            ->where('id', $ticketTypeId)
            ->where('sold', '>=', $quantity)
            ->decrement('sold', $quantity);

        return $affected > 0;
    }
}
