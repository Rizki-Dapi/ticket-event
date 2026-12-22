<?php

namespace App\Repositories\Interfaces\Catalog;

use App\Enums\StatusEventEnum;
use App\Models\Event;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

interface EventRepositoryInterface
{
    public function findById(int $id): ?Event;

    public function findPublishedBySlug(string $slug): ?Event;

    public function findTrashedEventById(int $id): ?Event;

    public function findTrashedEvent(?string $slug = null, ?string $creatorName = null): ?Event;

    public function findByIdForShareLock(int $eventId): Event;

    public function slugExists(string $slug, ?int $ignoreEventId = null): bool;

    public function getDraftEvents(int $perPage = 10): LengthAwarePaginator;

    public function getPendingReviewEvents(int $perPage = 10): LengthAwarePaginator;

    public function getPublishedEvents(
        ?string $search = null,
        ?int $categoryId = null,
        ?string $city = null,
        bool $withCategory = true,
        int $perPage = 10
    ): LengthAwarePaginator;

    public function getOrganizerEvents(
        User $user,
        ?string $search = null,
        ?int $categoryId = null,
        ?string $city = null,
        ?StatusEventEnum $statusEvent = null,
        int $perPage = 10
    ): LengthAwarePaginator;

    public function getAdminEvents(
        ?string $search = null,
        ?string $city = null,
        ?string $creator = null,
        string $saleStatus = 'all',
        int $perPage = 10
    ): LengthAwarePaginator;

    public function create(array $data): Event;

    public function update(Event $event, array $data): Event;

    public function findByIdForUpdate(int $id): Event;

    public function updateStatus(Event $event, StatusEventEnum $status): bool;

    public function delete(Event $event): void;

    public function restore(int $id): bool;
}
