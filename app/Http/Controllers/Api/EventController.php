<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusEventEnum;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\RejectEventRequest;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\Catalog\EventService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\JsonResponse;

class EventController extends Controller
{
    public function __construct(private readonly EventService $eventService) {}

    // public
    public function index(Request $request): JsonResponse
    {
        $events = $this->eventService->getPublishedEvent(
            search: $request->query('search'),
            categoryId: $request->filled('category_id') ? (int) $request->query('category_id') : null,
            city: $request->query('city'),
            perPage: $this->perPage($request)
        );

        return ResponseHelper::paginated($events, EventResource::class, 'Events retrieved successfully');
    }

    public function show(string $slug): JsonResponse
    {
        return ResponseHelper::success(
            message: 'Event retrieved successfully',
            data: new EventResource($this->eventService->findBySlug($slug))
        );
    }

    // Orginazer
    public function indexOwn(Request $request): JsonResponse
    {
        Gate::authorize('viewEventOwn', Event::class);

        $events = $this->eventService->getOrganizerEvents(
            actingUser: $request->user(),
            search: $request->query('search'),
            categoryId: $request->filled('category_id') ? (int) $request->query('category_id') : null,
            city: $request->query('city'),
            statusEvent: StatusEventEnum::tryFrom((string) $request->query('status')),
            perPage: $this->perPage($request),
        );

        return ResponseHelper::paginated($events, EventResource::class, 'Events retrieved successfully');
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        Gate::authorize('createEvent', Event::class);

        $data = $request->validated();
        $ticketTypes = Arr::pull($data, 'ticket_types', []);

        $event = $this->eventService->createEvent($request->user(), $data, $ticketTypes);

        return ResponseHelper::success(
            message: 'Event created successfully',
            data: new EventResource($event),
            status: 201,
        );
    }

    public function update(UpdateEventRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('updateEventByOrganizer', $event);

        $event = $this->eventService->updateEvent($request->user(), $event->id, $request->validated());

        return ResponseHelper::success(
            message: 'Event updated successfully',
            data: new EventResource($event),
        );
    }

    public function submit(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('updateEventByOrganizer', $event);

        return ResponseHelper::success(
            message: 'Event submitted for review',
            data: new EventResource($this->eventService->submitForReview($request->user(), $event->id)),
        );
    }

    public function maintenance(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('updateEventByOrganizer', $event);

        return ResponseHelper::success(
            message: 'Event set to maintenance',
            data: new EventResource($this->eventService->setMaintenance($request->user(), $event->id)),
        );
    }

    public function resume(Event $event): JsonResponse
    {
        Gate::authorize('updateEventByOrganizer', $event);

        return ResponseHelper::success(
            message: 'Event resumed',
            data: new EventResource($this->eventService->resumeEvent($event->id)),
        );
    }

    // admin
    public function indexAdmin(Request $request): JsonResponse
    {
        Gate::authorize('updateEventByAdmin', Event::class);

        $events = $this->eventService->getAdminEvents(
            search: $request->query('search'),
            city: $request->query('city'),
            creator: $request->query('creator'),
            saleStatus: (string) $request->query('sale_status', 'all'),
            perPage: $this->perPage($request),
        );

        return ResponseHelper::paginated($events, EventResource::class, 'Events retrieved successfully');
    }

    public function pendingReview(Request $request): JsonResponse
    {
        Gate::authorize('updateEventByAdmin', Event::class);

        return ResponseHelper::paginated(
            $this->eventService->getPendingReviewEvents($this->perPage($request)),
            EventResource::class,
            'Events waiting for review retrieved successfully',
        );
    }

    public function approve(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('updateEventByAdmin', Event::class);

        return ResponseHelper::success(
            message: 'Event approved',
            data: new EventResource($this->eventService->approveEvent($request->user(), $event->id)),
        );
    }

    public function reject(RejectEventRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('updateEventByAdmin', Event::class);

        return ResponseHelper::success(
            message: 'Event rejected',
            data: new EventResource($this->eventService->rejectEvent(
                $request->user(),
                $event->id,
                $request->validated('reason'),
            )),
        );
    }

    public function destroy(Event $event): JsonResponse
    {
        Gate::authorize('delete', $event);

        $this->eventService->deleteEvent($event);

        return ResponseHelper::success(message: 'Event deleted successfully');
    }

    public function restore(Event $event): JsonResponse
    {
        Gate::authorize('restore', $event);

        $this->eventService->restoreEvent($event->id);

        return ResponseHelper::success(message: 'Event restored successfully');
    }

    private function perPage(Request $request): int
    {
        return min(max((int) $request->query('per_page', 10), 1), 50);
    }
}
