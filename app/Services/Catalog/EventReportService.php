<?php

namespace App\Services\Catalog;

use App\Models\Event;
use App\Repositories\Interfaces\Catalog\EventReportRepositoryInterface;
use Illuminate\Support\Collection;

class EventReportService
{
    public function __construct(private readonly EventReportRepositoryInterface $eventReportRepository) {}

    public function getSalesReport(Event $event): Collection
    {
        return $this->eventReportRepository->getTickeyTypeSales($event->id);
    }

    public function getUnmetDemandReport(Event $event): Collection
    {
        return $this->eventReportRepository->getUnmeDemand($event->id);
    }

    public function getEventReport(Event $event): array
    {
        $sales = $this->getSalesReport($event);

        $unmetDemand = $this->getUnmetDemandReport($event)->keyBy('ticket_type_id');

        $tickets = $sales->map(function ($ticket) use ($unmetDemand) {
            $demand = $unmetDemand->get($ticket->id);

            $quota = (int) $ticket->quota;
            $reserved = (int) $ticket->reserved;
            $sold = (int) $ticket->sold;
            $unmetQuantity = (int) ($demand->quantity ?? 0);

            return [
                'ticket_type_id' => (int) $ticket->id,
                'ticket_type_name' => $ticket->name,
                'price' => $ticket->price,
                'quota' => $quota,
                'reserved' => $reserved,
                'sold' => $sold,
                'available' => $quota - $reserved - $sold,
                'revenue' => $ticket->revenue,
                'refunded_amount' => $ticket->refunded_amount,
                'expired_quantity' => (int) $ticket->expired_quantity,
                'unmet_demand_users' => (int) ($demand->users ?? 0),
                'unmet_demand_quantity' => $unmetQuantity,
                'estimated_demand_quantity' => $sold
                    + $reserved
                    + $unmetQuantity,
            ];
        });

        return [
            'event_id' => $event->id,

            'summary' => [
                'ticket_types_count' => $tickets->count(),
                'quota' => (int) $tickets->sum('quota'),
                'reserved' => (int) $tickets->sum('reserved'),
                'sold' => (int) $tickets->sum('sold'),
                'available' => (int) $tickets->sum('available'),
                'revenue' => $this->sumMoney($sales, 'revenue'),
                'refunded_amount' => $this->sumMoney(
                    $sales,
                    'refunded_amount'
                ),
                'expired_quantity' => (int) $tickets->sum(
                    'expired_quantity'
                ),
                'unmet_demand_users' => (int) $tickets->sum(
                    'unmet_demand_users'
                ),
                'unmet_demand_quantity' => (int) $tickets->sum(
                    'unmet_demand_quantity'
                ),
                'estimated_demand_quantity' => (int) $tickets->sum(
                    'estimated_demand_quantity'
                ),
            ],

            'tickets' => $tickets->values()->all(),
        ];
    }

    private function sumMoney(Collection $rows, string $field): string
    {
        $totalCount = $rows->sum(
            fn ($row) => (int) round((float) $row->{$field} * 100)
        );

        return number_format($totalCount / 100, 2, '.', '');
    }
}
