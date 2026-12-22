<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\StockRejectionResource;
use App\Models\Event;
use App\Models\TicketType;
use App\Services\Catalog\EventReportService;
use App\Services\Stock\StockRejectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\JsonResponse;

class EventReportController extends Controller
{
    public function __construct(
        private readonly EventReportService $reportService,
        private readonly StockRejectionService $stockRejectionService,
    ) {}

    public function show(Event $event): JsonResponse
    {
        Gate::authorize('viewSales', $event);

        return ResponseHelper::success(
            message: 'Event report retrieved successfully',
            data: $this->reportService->getEventReport($event),
        );
    }

    public function stockRejectionsByEvent(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('viewReport', $event);

        return ResponseHelper::success(
            message: 'Stock rejections retrieved successfully',
            data: StockRejectionResource::collection($this->stockRejectionService->getByEvent($event, $request->user())),
        );
    }

    public function stockRejectionsByTicketType(Request $request, TicketType $ticketType): JsonResponse
    {
        $event = $ticketType->event()->withTrashed()->firstOrFail();

        Gate::authorize('viewReport', $event);

        return ResponseHelper::success(
            message: 'Stock rejections retrieved successfully',
            data: StockRejectionResource::collection(
                $this->stockRejectionService->getByTicketType($ticketType, $request->user())
            ),
        );
    }
}
