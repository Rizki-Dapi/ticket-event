<?php

namespace App\Repositories\Catalog;

use App\Enums\StatusEventEnum;
use App\Models\Event;
use App\Models\User;
use App\Repositories\Interfaces\Catalog\EventRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Override;

class EventRepository implements EventRepositoryInterface
{
    #[Override]
    public function findById(int $id): ?Event
    {
        return Event::find($id);
    }

    #[Override]
    public function findPublishedBySlug(string $slug): ?Event
    {
        return Event::where('slug', $slug)->where('status', StatusEventEnum::PUBLISHED)->first();
    }

    #[Override]
    public function findTrashedEventById(int $id): ?Event
    {
        return Event::onlyTrashed()->find($id);
    }

    #[Override]
    public function findTrashedEvent(?string $slug = null, ?string $creatorName = null): ?Event
    {
        return Event::onlyTrashed()
            ->when($slug, fn ($query) => $query->where('slug', $slug))
            ->when($creatorName, fn ($query) => $query->whereHas(
                'creator',
                fn ($query) => $query->where('name', 'ILIKE', "%{$creatorName}%")
            ))
            ->first();
    }

    #[Override]
    public function findByIdForShareLock(int $eventId): Event
    {
        return Event::sharedLock()->findOrFail(($eventId));
    }

    #[Override]
    public function slugExists(string $slug, ?int $ignoreEventId = null): bool
    {
        return Event::query()
            ->where('slug', $slug)
            ->when($ignoreEventId, fn ($query, $id) => $query->whereKeyNot($id))
            ->exists();
    }

    #[Override]
    public function getPendingReviewEvents(int $perPage = 10): LengthAwarePaginator
    {
        return Event::query()
            ->with(['category', 'creator'])
            ->where('status', StatusEventEnum::PENDING_REVIEW)
            ->oldest()
            ->paginate($perPage);
    }

    #[Override]
    public function getDraftEvents(int $perPage = 10): LengthAwarePaginator
    {
        return Event::query()
            ->with(['category', 'creator'])
            ->where('status', StatusEventEnum::DRAFT)
            ->latest()
            ->paginate($perPage);
    }

    #[Override]
    public function getAdminEvents(?string $search = null, ?string $city = null, ?string $creator = null, string $saleStatus = 'all', int $perPage = 10): LengthAwarePaginator
    {
        return Event::query()
            ->with('category', 'creator')
            ->when($search, fn ($query, $search) => $query->where('title', 'ILIKE', "%{$search}%"))
            ->when($city, fn ($query, $city) => $query->where('city', $city))
            ->when($creator, fn ($query, $creator) => $query->whereHas(
                'creator',
                fn ($query) => $query->where('name', 'ILIKE', "%{$creator}%")
            ))
            ->when(
                $saleStatus === 'on_sale',
                fn ($query) => $query
                    ->where('status', StatusEventEnum::PUBLISHED)
                    ->where('sales_start_at', '<=', now())
                    ->where('sales_end_at', '>', now())
            )
            ->when(
                $saleStatus === 'ended',
                fn ($query) => $query
                    ->whereNotNull('sales_end_at')
                    ->where('sales_end_at', '<=', now())
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    #[Override]
    public function getOrganizerEvents(User $user, ?string $search = null, ?int $categoryId = null, ?string $city = null, ?StatusEventEnum $statusEvent = null, int $perPage = 10): LengthAwarePaginator
    {
        return Event::query()
            ->where('created_by', $user->id)
            ->when(
                $search,
                fn ($query, $search) => $query->where('title', 'ILIKE', "%{$search}%")
            )
            ->when(
                $categoryId,
                fn ($query, $categoryId) => $query->where('category_id', $categoryId)
            )
            ->when(
                $city,
                fn ($query, $city) => $query->where('city', $city)
            )
            ->when(
                $statusEvent,
                fn ($query, $statusEvent) => $query->where('status', $statusEvent)
            )
            ->with('category')
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    #[Override]
    public function getPublishedEvents(?string $search = null, ?int $categoryId = null, ?string $city = null, bool $withCategory = true, int $perPage = 10): LengthAwarePaginator
    {
        return Event::query()
            ->where('status', StatusEventEnum::PUBLISHED)
            ->whereNotNull('sales_start_at')
            ->whereNotNull('sales_end_at')
            ->where('sales_start_at', '<=', now())
            ->where('sales_end_at', '>', now())
            ->when(
                $search,
                fn ($query, $search) => $query->where('title', 'ILIKE', "%{$search}%")
            )
            ->when(
                $categoryId,
                fn ($query, $categoryId) => $query->where('category_id', $categoryId)
            )
            ->when(
                $city,
                fn ($query, $city) => $query->where('city', $city)
            )
            ->when(
                $withCategory,
                fn ($query) => $query->with('category')
            )
            ->orderBy('starts_at')
            ->paginate($perPage);
    }

    #[Override]
    public function create(array $data): Event
    {
        return Event::create($data);
    }

    #[Override]
    public function update(Event $event, array $data): Event
    {
        $event->update($data);

        return $event->refresh();
    }

    #[Override]
    public function findByIdForUpdate(int $id): Event
    {
        return Event::query()
            ->lockForUpdate()
            ->findOrFail($id);
    }

    #[Override]
    public function updateStatus(Event $event, StatusEventEnum $status): bool
    {
        return $event->update(['status' => $status]);
    }

    #[Override]
    public function delete(Event $event): void
    {
        $event->delete();
    }

    #[Override]
    public function restore(int $id): bool
    {
        $event = Event::onlyTrashed()->findOrFail($id);

        return $event->restore();
    }
}
