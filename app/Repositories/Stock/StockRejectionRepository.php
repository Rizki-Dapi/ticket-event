<?php

namespace App\Repositories\Stock;

use App\Models\Event;
use App\Models\StockRejection;
use App\Models\TicketType;
use App\Repositories\Interfaces\Stock\StockRejectionRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Override;

class StockRejectionRepository implements StockRejectionRepositoryInterface
{
    #[Override]
    public function getByTicketType(TicketType $ticketType): Collection
    {
        return $ticketType->stockRejections()->latest('created_at')->get();
    }

    #[Override]
    public function getByEvent(Event $event): Collection
    {
        return StockRejection::query()
            ->whereHas(
                'ticketType',
                fn ($query) => $query->where('event_id', $event->id)
            )
            ->latest('created_at')
            ->get();
    }

    #[Override]
    public function getAggregateByTicketType(TicketType $ticketType): SupportCollection
    {
        return $this->aggregate()
            ->where('tt.id', $ticketType->id)
            ->get();
    }

    #[Override]
    public function getAggregateByEvent(Event $event): SupportCollection
    {
        return $this->aggregate()
            ->where('tt.event_id', $event->id)
            ->get();
    }

    #[Override]
    public function create(array $data): StockRejection
    {
        return StockRejection::create($data);
    }

    /**
     * Ringkasan per tipe tiket tanpa identitas pembeli.
     */
    private function aggregate(): Builder
    {
        return DB::table('stock_rejections as sr')
            ->join('ticket_types as tt', 'tt.id', '=', 'sr.ticket_type_id')
            ->groupBy('tt.id', 'tt.name')
            ->orderBy('tt.id')
            ->select([
                'tt.id as ticket_type_id',
                'tt.name as ticket_type_name',
            ])
            ->selectRaw('COUNT(*) AS rejections')
            ->selectRaw('COUNT(DISTINCT sr.user_id) AS users')
            ->selectRaw('SUM(sr.requested_quantity) AS requested_quantity');
    }
}
