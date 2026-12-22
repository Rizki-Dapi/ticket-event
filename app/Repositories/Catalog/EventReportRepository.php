<?php

namespace App\Repositories\Catalog;

use App\Enums\StatusPaymentEnum;
use App\Repositories\Interfaces\Catalog\EventReportRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Override;

class EventReportRepository implements EventReportRepositoryInterface
{
    #[Override]
    public function getTickeyTypeSales(int $eventId): Collection
    {
        $refunded = DB::table('refund_tickets as rt')
            ->join('refunds as r', 'r.id', '=', 'rt.refund_id')
            ->join('tickets as t', 't.id', '=', 'rt.ticket_id')
            ->where('r.status', StatusPaymentEnum::SUCCEEDEDD->value)
            ->groupBy('t.ticket_type_id')
            ->select('t.ticket_type_id')
            ->selectRaw('SUM(rt.amount) AS refunded_amount');

        return DB::table('ticket_types as tt')
            ->leftJoin('order_items as oi', 'oi.ticket_type_id', '=', 'tt.id')
            ->leftJoin('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoinSub($refunded, 'rf', 'rf.ticket_type_id', '=', 'tt.id')
            ->where('tt.event_id', $eventId)
            ->groupBy(
                'tt.id',
                'tt.name',
                'tt.price',
                'tt.quota',
                'tt.reserved',
                'tt.sold',
            )
            ->orderBy('tt.id')
            ->select([
                'tt.id',
                'tt.name',
                'tt.price',
                'tt.quota',
                'tt.reserved',
                'tt.sold',
            ])
            ->selectRaw(
                "COALESCE(
                    SUM(CASE WHEN o.status IN ('paid', 'refunded')
                        THEN oi.subtotal ELSE 0 END), 0
                ) - COALESCE(MAX(rf.refunded_amount), 0) AS revenue"
            )
            ->selectRaw(
                'COALESCE(MAX(rf.refunded_amount), 0) AS refunded_amount'
            )
            ->selectRaw(
                "COALESCE(
                    SUM(CASE WHEN o.status = 'expired'
                        THEN oi.quantity ELSE 0 END), 0
                ) AS expired_quantity"
            )
            ->get();
    }

    #[Override]
    public function getUnmeDemand(int $eventId): Collection
    {
        $perUser = DB::table('stock_rejections as sr')
            ->join('ticket_types as tt', 'tt.id', '=', 'sr.ticket_type_id')
            ->where('tt.event_id', $eventId)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('order_items as oi')
                    ->join('orders as o', 'o.id', '=', 'oi.order_id')
                    ->whereColumn('oi.ticket_type_id', 'sr.ticket_type_id')
                    ->whereColumn('o.user_id', 'sr.user_id')
                    ->where('o.status', 'paid');
            })
            ->groupBy('sr.ticket_type_id', 'sr.user_id')
            ->select([
                'sr.ticket_type_id',
                'sr.user_id',
            ])
            ->selectRaw('MAX(sr.requested_quantity) AS quantity');

        return DB::query()
            ->fromsub($perUser, 'per_user')
            ->groupBy('ticket_type_id')
            ->select('ticket_type_id')
            ->selectRaw('COUNT(*) AS users')
            ->selectRaw('SUM(quantity) AS quantity')
            ->get();
    }
}
