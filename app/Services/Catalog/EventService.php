<?php

namespace App\Services\Catalog;

use App\Enums\StatusEventEnum;
use App\Enums\StatusTicketTypeEnum;
use App\Exceptions\OwnerException;
use App\Models\Event;
use App\Models\User;
use App\Repositories\Interfaces\Catalog\EventRepositoryInterface;
use App\Repositories\Interfaces\Catalog\TicketTypeRepositoryInterface;
use App\Repositories\Interfaces\LogRepositoryInterface;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventService
{
    public function __construct(
        private readonly EventRepositoryInterface $eventRepository,
        private readonly TicketTypeRepositoryInterface $ticketTypeRepository,
        private readonly LogRepositoryInterface $logRepository,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $ticketTypes
     */
    public function createEvent(User $user, array $data, array $ticketTypes = []): Event
    {
        $event = DB::transaction(function () use ($user, $data, $ticketTypes) {
            $event = $this->eventRepository->create([
                ...$data,
                'slug' => $this->generateUniqueSlug($data['title']),
                'created_by' => $user->id,
                'status' => StatusEventEnum::DRAFT,
            ]);

            foreach ($ticketTypes as $ticketType) {
                $this->ticketTypeRepository->create([
                    ...$ticketType,
                    'event_id' => $event->id,
                ]);
            }

            $this->logRepository->record([
                'user_id' => $user->id,
                'action' => 'user.create_event',
            ]);

            return $event->load(['category', 'ticketTypes']);
        });

        $this->clearPublicEventCache();

        return $event;
    }

    public function findBySlug(string $slug): Event
    {
        $key = 'published:slug:'.hash('sha256', $slug);

        $event = Cache::tags(['public-events'])->remember(
            $key,
            now()->addSeconds(30),
            fn () => $this->eventRepository->findPublishedBySlug($slug),
        );

        return $event ?? throw (new ModelNotFoundException)->setModel(Event::class);
    }

    public function findTrashedEvent(?string $slug = null, ?string $creatorName = null): Event
    {
        return $this->eventRepository->findTrashedEvent($slug, $creatorName)
            ?? throw (new ModelNotFoundException)->setModel(Event::class);
    }

    public function getDraftEvent(int $perPage): LengthAwarePaginator
    {
        return $this->eventRepository->getDraftEvents($perPage);
    }

    public function getPendingReviewEvents(int $perPage = 10): LengthAwarePaginator
    {
        return $this->eventRepository->getPendingReviewEvents($perPage);
    }

    public function getPublishedEvent(?string $search, ?int $categoryId, ?string $city, bool $withCategory = true, int $perPage = 10): LengthAwarePaginator
    {
        $filters = [
            'search' => $search,
            'category_id' => $categoryId,
            'city' => $city,
            'per_page' => $perPage,
            'page' => LengthAwarePaginator::resolveCurrentPage(),
        ];

        $key = 'published:list'.hash(
            'sha256',
            json_encode($filters, JSON_THROW_ON_ERROR),
        );

        $cache = Cache::tags(['public-events']);
        $events = $cache->get($key);

        if (! $events instanceof LengthAwarePaginator) {
            $events = $this->eventRepository->getPublishedEvents(
                $search,
                $categoryId,
                $city,
                false,
                $perPage,
            );

            $ttl = $this->publishedEventsCacheTtl($events);

            if ($ttl > 0) {
                $cache->put($key, $events, now()->addSeconds($ttl));
            }
        }

        $events->getCollection()->load('category');

        return $events;
    }

    public function getOrganizerEvents(User $actingUser, ?string $search, ?int $categoryId, ?string $city, ?StatusEventEnum $statusEvent, int $perPage = 10): LengthAwarePaginator
    {
        return $this->eventRepository->getOrganizerEvents($actingUser, $search, $categoryId, $city, $statusEvent, $perPage);
    }

    public function getAdminEvents(?string $search, ?string $city, ?string $creator, string $saleStatus = 'all', int $perPage = 10): LengthAwarePaginator
    {
        $event = $this->eventRepository->getAdminEvents($search, $city, $creator, $saleStatus, $perPage);

        $event->getCollection()->load(['category', 'creator']);

        return $event;
    }

    public function updateStatusEvent(int $eventId, StatusEventEnum $status): Event
    {
        $event = DB::transaction(function () use ($eventId, $status) {
            $event = $this->eventRepository->findByIdForUpdate($eventId);

            $this->transition($event, $status);

            return $event->refresh()->load(['category', 'ticketTypes']);
        });

        $this->clearPublicEventCache();

        return $event;
    }

    public function submitForReview(User $user, int $eventId): Event
    {
        $event = DB::transaction(function () use ($user, $eventId) {
            $event = $this->eventRepository->findByIdForUpdate($eventId);

            if ($event->created_by !== $user->id) {
                throw new OwnerException(
                    'You cannot submit an event that does not belong to you.'
                );
            }

            $this->transition($event, StatusEventEnum::PENDING_REVIEW);

            $this->logRepository->record([
                'user_id' => $user->id,
                'action' => 'user.submit_event_for_review',
                'context' => ['event_id' => $event->id],
            ]);

            return $event->refresh()->load(['category', 'ticketTypes']);
        });

        $this->clearPublicEventCache();

        return $event;
    }

    public function approveEvent(User $admin, int $eventId): Event
    {
        $event = DB::transaction(function () use ($admin, $eventId) {
            $event = $this->eventRepository->findByIdForUpdate($eventId);

            $this->transition($event, StatusEventEnum::PUBLISHED);

            $this->logRepository->record([
                'user_id' => $admin->id,
                'action' => 'admin.approve_event',
                'context' => ['event_id' => $event->id],
            ]);

            return $event->refresh()->load(['category', 'ticketTypes']);
        });

        $this->clearPublicEventCache();

        return $event;
    }

    public function rejectEvent(User $admin, int $eventId, ?string $reason = null): Event
    {
        $event = DB::transaction(function () use ($admin, $eventId, $reason) {
            $event = $this->eventRepository->findByIdForUpdate($eventId);

            $this->transition($event, StatusEventEnum::REJECTED);

            $this->logRepository->record([
                'user_id' => $admin->id,
                'action' => 'admin.reject_event',
                'context' => ['event_id' => $event->id, 'reason' => $reason],
            ]);

            return $event->refresh()->load(['category', 'ticketTypes']);
        });

        $this->clearPublicEventCache();

        return $event;
    }

    public function updateEvent(User $user, int $eventId, array $data): Event
    {
        $event = DB::transaction(function () use ($user, $eventId, $data) {
            $event = $this->eventRepository->findByIdForUpdate($eventId);

            if ($event->created_by !== $user->id) {
                throw new OwnerException(
                    'You cannot update a event that does not belong to you.'
                );
            }

            unset($data['slug'], $data['status'], $data['created_by']);

            $updatedEvent = $this->eventRepository->update($event, $data);

            $this->logRepository->record([
                'action' => 'user.updated_event',
                'user_id' => $user->id,
                'context' => [
                    'user_id' => $event->created_by,
                    'event_id' => $event->id,
                ],
            ]);

            return $updatedEvent->load(['category', 'ticketTypes']);
        });

        $this->clearPublicEventCache();

        return $event;
    }

    public function setMaintenance(User $user, int $eventId): Event
    {
        $event = DB::transaction(function () use ($user, $eventId) {
            $event = $this->eventRepository->findByIdForUpdate($eventId);

            if ($event->created_by !== $user->id) {
                throw new OwnerException(
                    'You cannot update a event that does not belong to you.'
                );
            }

            if ($event->status !== StatusEventEnum::PUBLISHED) {
                throw ValidationException::withMessages([
                    'status' => 'Only published event can be maintenance.',
                ]);
            }

            $this->transition($event, StatusEventEnum::MAINTENANCE);

            return $event->refresh();
        });

        $this->clearPublicEventCache();

        return $event;
    }

    public function resumeEvent(int $eventId): Event
    {
        $event = DB::transaction(function () use ($eventId) {
            $event = $this->eventRepository->findByIdForUpdate($eventId);

            if ($event->status !== StatusEventEnum::MAINTENANCE) {
                throw ValidationException::withMessages([
                    'status' => 'Only events in maintenance can be resumed.',
                ]);
            }

            $this->transition($event, StatusEventEnum::PUBLISHED);

            return $event->refresh();
        });

        $this->clearPublicEventCache();

        return $event;
    }

    public function deleteEvent(Event $event): void
    {
        $this->eventRepository->delete($event);

        $this->logRepository->record([
            'action' => 'user.delete_event',
            'context' => [
                'user_id' => $event->created_by,
                'event_id' => $event->id,
            ],
        ]);

        $this->clearPublicEventCache();
    }

    public function restoreEvent(int $eventId): bool
    {
        $restored = DB::transaction(function () use ($eventId): bool {
            $trashed = $this->eventRepository->findTrashedEventById($eventId)
                ?? throw (new ModelNotFoundException)->setModel(Event::class, [$eventId]);

            if ($this->eventRepository->slugExists($trashed->slug, $trashed->id)) {
                $this->eventRepository->update($trashed, [
                    'slug' => $this->generateUniqueSlug($trashed->title, $trashed->id),
                ]);
            }

            return $this->eventRepository->restore($eventId);
        });

        if ($restored) {
            $this->clearPublicEventCache();
        }

        $this->logRepository->record([
            'action' => 'admin.restore_event',
            'context' => ['event_id' => $eventId],
        ]);

        return $restored;
    }

    private function transition(Event $event, StatusEventEnum $target): void
    {
        if (! $event->status->canTransitionTo($target)) {
            throw new DomainException(
                "An event cannot move from {$event->status->value} to {$target->value}."
            );
        }

        if (in_array($target, [StatusEventEnum::PENDING_REVIEW, StatusEventEnum::PUBLISHED], true)) {
            $this->assertReadyForSale($event);
        }

        $this->eventRepository->updateStatus($event, $target);
    }

    private function assertReadyForSale(Event $event): void
    {
        $errors = [];

        if (! $event->sales_start_at || ! $event->sales_end_at) {
            $errors['sales_period'] = 'Sales start and end must be set.';
        } elseif ($event->sales_end_at->lte($event->sales_start_at)) {
            $errors['sales_period'] = 'Sales end must be after sales start.';
        } elseif ($event->sales_end_at->isPast()) {
            $errors['sales_period'] = 'The sales period has already ended.';
        }

        $hasSellableTicketType = $event->ticketTypes()
            ->where('status', StatusTicketTypeEnum::ACTIVE->value)
            ->where('quota', '>', 0)
            ->exists();

        if (! $hasSellableTicketType) {
            $errors['ticket_types'] = 'At least one active ticket type with quota is required.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function generateUniqueSlug(string $title, ?int $ignoreEventId = null): string
    {
        $base = Str::slug($title) ?: 'event';
        $slug = $base;
        $suffix = 2;

        while ($this->eventRepository->slugExists($slug, $ignoreEventId)) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    private function publishedEventsCacheTtl(LengthAwarePaginator $events): int
    {
        $ttl = 30;
        $now = now()->getTimestamp();

        foreach ($events as $event) {
            if (! $event->sales_end_at) {
                continue;
            }

            $remaining = $event->sales_end_at->getTimestamp() - $now - 1;

            if ($remaining <= 1) {
                return 0;
            }

            $ttl = min($ttl, $remaining);
        }

        return $ttl;
    }

    private function clearPublicEventCache(): void
    {
        Cache::tags(['public-events'])->flush();
    }
}
