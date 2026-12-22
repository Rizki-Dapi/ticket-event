<?php

namespace App\Repositories\Interfaces\Catalog;

use App\Enums\StatusTicketTypeEnum;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Collection;

interface TicketTypeRepositoryInterface
{
    public function findById(int $id): ?TicketType;

    public function findAvailableById(int $ticketTypeId): TicketType;

    public function getByEvent(int $eventId): Collection;

    public function getAvailableByEvent(int $eventId): Collection;

    public function getTicketTypesStatusMaintenance(): Collection;

    public function create(array $data): TicketType;

    public function update(TicketType $ticketType, array $data): TicketType;

    public function findByIdForUpdate(int $id): TicketType;

    public function updateStatus(TicketType $ticketType, StatusTicketTypeEnum $status): bool;

    public function delete(TicketType $ticketType): void;

    public function hasOrderItem(int $ticketTypeId): bool;
}
