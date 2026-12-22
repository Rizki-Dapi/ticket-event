<?php

namespace App\Services\Catalog;

use App\Enums\StatusTicketTypeEnum;
use App\Exceptions\OwnerException;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use App\Repositories\Interfaces\Catalog\EventRepositoryInterface;
use App\Repositories\Interfaces\Catalog\TicketTypeRepositoryInterface;
use App\Repositories\Interfaces\LogRepositoryInterface;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketTypeService
{
    public function __construct(
        private readonly TicketTypeRepositoryInterface $ticketTypeRepository,
        private readonly EventRepositoryInterface $eventRepository,
        private readonly LogRepositoryInterface $logRepository
    ) {}

    public function createTicketType(int $eventId, User $user, array $data): TicketType
    {
        $event = $this->eventRepository->findById($eventId)
            ?? throw (new ModelNotFoundException)->setModel(Event::class, [$eventId]);

        if ($event->created_by !== $user->id) {
            throw new OwnerException(
                'You cannot create a ticket for an event that does not belong to you.'
            );
        }

        // reserved/sold dikelola sistem (default 0), bukan input pengguna.
        unset($data['reserved'], $data['sold']);

        $ticketType = $this->ticketTypeRepository->create([
            ...$data,
            'event_id' => $eventId,
        ]);

        $this->logRepository->record([
            'user_id' => $user->id,
            'action' => 'user.add_ticketType',
        ]);

        return $ticketType;
    }

    public function findById(int $ticketTypeId): TicketType
    {
        $ticketType = $this->ticketTypeRepository->findById($ticketTypeId)
            ?? throw (new ModelNotFoundException)->setModel(TicketType::class, [$ticketTypeId]);

        return $ticketType->load('event');
    }

    public function findAvailableById(int $ticketTypeId): TicketType
    {
        return $this->ticketTypeRepository->findAvailableById($ticketTypeId);
    }

    public function getAvailableByEvent(int $eventId): Collection
    {
        return $this->ticketTypeRepository->getAvailableByEvent($eventId);
    }

    public function getByEvent(int $eventId): Collection
    {
        return $this->ticketTypeRepository->getByEvent($eventId);
    }

    public function getTicketTypeMaintenance(): Collection
    {
        return $this->ticketTypeRepository->getTicketTypesStatusMaintenance();
    }

    public function updateTicketType(TicketType $ticketType, User $user, array $data): TicketType
    {
        if ($ticketType->event->created_by !== $user->id) {
            throw new OwnerException(
                'You cannot update a ticket that does not belong to you.'
            );
        }

        $updated = DB::transaction(function () use ($ticketType, $user, $data) {
            $updated = $this->ticketTypeRepository->findByIdForUpdate($ticketType->id);

            unset($data['reserved'], $data['sold'], $data['event_id']);

            if (array_key_exists('quota', $data)) {
                $inUse = (int) $updated->reserved + (int) $updated->sold;

                if ((int) $data['quota'] < $inUse) {
                    throw ValidationException::withMessages([
                        'quota' => "Quota cannot be lower than the {$inUse} tickets already reserved or sold.",
                    ]);
                }
            }

            $updatedTicketType = $this->ticketTypeRepository->update($updated, $data);

            $this->logRepository->record([
                'user_id' => $user->id,
                'action' => 'user.updated_ticket_type',
            ]);

            return $updatedTicketType;
        });

        return $updated;
    }

    public function updateStatusTicketType(User $user, int $ticketTypeId): TicketType
    {
        return DB::transaction(function () use ($user, $ticketTypeId) {
            $ticketType = $this->ticketTypeRepository->findByIdForUpdate($ticketTypeId);

            if ($ticketType->event->created_by !== $user->id) {
                throw new OwnerException(
                    'You cannot update a ticket that does not belong to you.'
                );
            }

            if ($ticketType->status !== StatusTicketTypeEnum::ACTIVE) {
                throw new DomainException(
                    'Only active ticket can be placed in maintenance. '
                );
            }

            $this->ticketTypeRepository->updateStatus($ticketType, StatusTicketTypeEnum::MAINTENANCE);

            return $ticketType->refresh();
        });
    }

    public function cancelTicketType(int $ticketTypeId): TicketType
    {
        return DB::transaction(function () use ($ticketTypeId) {
            $ticketType = $this->ticketTypeRepository->findByIdForUpdate($ticketTypeId);

            if ($ticketType->status !== StatusTicketTypeEnum::MAINTENANCE) {
                throw new DomainException(
                    'Only ticket in maintenance can be cancelled.'
                );
            }

            $this->ticketTypeRepository->updateStatus($ticketType, StatusTicketTypeEnum::CANCELLED);

            return $ticketType->refresh();
        });
    }
}
