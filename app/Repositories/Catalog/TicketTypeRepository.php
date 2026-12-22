<?php

namespace App\Repositories\Catalog;

use App\Enums\StatusTicketTypeEnum;
use App\Models\TicketType;
use App\Repositories\Interfaces\Catalog\TicketTypeRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Override;

class TicketTypeRepository implements TicketTypeRepositoryInterface
{
    #[Override]
    public function findById(int $id): ?TicketType
    {
        return TicketType::find($id);
    }

    #[Override]
    public function findAvailableById(int $ticketTypeId): TicketType
    {
        return TicketType::query()
            ->whereKey($ticketTypeId)
            ->where('status', StatusTicketTypeEnum::ACTIVE)
            ->whereRaw('(quota - reserved - sold) > 0')
            ->firstOrFail();
    }

    #[Override]
    public function getAvailableByEvent(int $eventId): Collection
    {
        return TicketType::query()
            ->where('event_id', $eventId)
            ->where('status', StatusTicketTypeEnum::ACTIVE)
            ->whereRaw('(quota - reserved - sold) > 0')
            ->orderBy('price')
            ->get();
    }

    #[Override]
    public function getByEvent(int $eventId): Collection
    {
        return TicketType::where('event_id', $eventId)->get();
    }

    #[Override]
    public function getTicketTypesStatusMaintenance(): Collection
    {
        return TicketType::where('status', StatusTicketTypeEnum::MAINTENANCE)->get();
    }

    #[Override]
    public function create(array $data): TicketType
    {
        return TicketType::create($data)->refresh();
    }

    #[Override]
    public function update(TicketType $ticketType, array $data): TicketType
    {
        $ticketType->update($data);

        return $ticketType->refresh();
    }

    #[Override]
    public function findByIdForUpdate(int $id): TicketType
    {
        return TicketType::lockForUpdate()->findOrFail($id);
    }

    #[Override]
    public function updateStatus(TicketType $ticketType, StatusTicketTypeEnum $status): bool
    {
        return $ticketType->update(['status' => $status]);
    }

    #[Override]
    public function delete(TicketType $ticketType): void
    {
        $ticketType->delete();
    }

    #[Override]
    public function hasOrderItem(int $ticketTypeId): bool
    {
        return TicketType::query()
            ->where('id', $ticketTypeId)
            ->whereHas(
                'orderItems',
                fn ($query) => $query->whereHas(
                    'order',
                    fn ($query) => $query->whereNotNull('paid_at')
                )
            )
            ->exists();
    }
}
