<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\ValidateTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Order;
use App\Models\Ticket;
use App\Services\Order\TicketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\JsonResponse;

class TicketController extends Controller
{
    public function __construct(private readonly TicketService $ticketService) {}

    public function index(Request $request): JsonResponse
    {
        return ResponseHelper::success(
            message: 'Tickets retrieved successfully',
            data: TicketResource::collection($this->ticketService->getByUser($request->user())),
        );
    }

    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        return ResponseHelper::success(
            message: 'Ticket retrieved successfully',
            data: new TicketResource($this->ticketService->findById($ticket->id, $request->user())),
        );
    }

    public function byOrder(Request $request, Order $order): JsonResponse
    {
        return ResponseHelper::success(
            message: 'Tickets retrieved successfully',
            data: TicketResource::collection($this->ticketService->getByOrder($order, $request->user())),
        );
    }

    public function validateTicket(ValidateTicketRequest $request): JsonResponse
    {
        Gate::authorize('validateTicket', Ticket::class);

        $ticket = $this->ticketService->validateTicket($request->validated('ticket_code'), $request->user());

        return ResponseHelper::success(
            message: 'Ticket validated successfully',
            data: new TicketResource($ticket),
        );
    }
}
