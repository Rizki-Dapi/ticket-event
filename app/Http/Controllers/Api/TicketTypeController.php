<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketTypeRequest;
use App\Http\Requests\UpdateTicketTypeRequest;
use App\Http\Resources\TicketTypeResource;
use App\Models\Event;
use App\Models\TicketType;
use App\Services\Catalog\EventService;
use App\Services\Catalog\TicketTypeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\JsonResponse;

class TicketTypeController extends Controller
{
    public function __construct(
        private readonly TicketTypeService $ticketTypeService,
        private readonly EventService $eventService,
    ) {}

    public function indexAvailable(string $slug): JsonResponse
    {
        $event = $this->eventService->findBySlug($slug);

        return ResponseHelper::success(
            message: 'Available ticket types retrieved successfully',
            data: TicketTypeResource::collection($this->ticketTypeService->getAvailableByEvent($event->id)),
        );
    }

    public function indexOwn(Event $event): JsonResponse
    {
        Gate::authorize('updateEventByOrganizer', $event);

        return ResponseHelper::success(
            message: 'Ticket types retrieved successfully',
            data: TicketTypeResource::collection($this->ticketTypeService->getByEvent($event->id)),
        );
    }

    public function store(StoreTicketTypeRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('createTicketType', TicketType::class);

        $ticketType = $this->ticketTypeService->createTicketType($event->id, $request->user(), $request->validated());

        return ResponseHelper::success(
            message: 'Ticket type created successfully',
            data: new TicketTypeResource($ticketType),
            status: 201,
        );
    }

    public function update(UpdateTicketTypeRequest $request, TicketType $ticketType): JsonResponse
    {
        Gate::authorize('updateTicketType', TicketType::class);

        $ticketType = $this->ticketTypeService->updateTicketType($ticketType, $request->user(), $request->validated());

        return ResponseHelper::success(
            message: 'Ticket type updated successfully',
            data: new TicketTypeResource($ticketType),
        );
    }

    public function maintenance(Request $request, TicketType $ticketType): JsonResponse
    {
        Gate::authorize('updateTicketTypeStatus', TicketType::class);

        $ticketType = $this->ticketTypeService->updateStatusTicketType($request->user(), $ticketType->id);

        return ResponseHelper::success(
            message: 'Ticket type status updated successfully',
            data: new TicketTypeResource($ticketType),
        );
    }

    public function cancel(TicketType $ticketType): JsonResponse
    {
        Gate::authorize('updateCancelTicketType', TicketType::class);

        return ResponseHelper::success(
            message: 'Ticket type cancelled successfully',
            data: new TicketTypeResource($this->ticketTypeService->cancelTicketType($ticketType->id)),
        );
    }
}
