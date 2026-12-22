<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelOrderRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\OrderStatusHistoryResource;
use App\Models\Order;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusHistoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\JsonResponse;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly OrderStatusHistoryService $historyService,
    ) {}

    public function store(StoreOrderRequest $request): JsonResponse
    {
        Gate::authorize('createOrder', Order::class);

        $order = $this->orderService->createOrder($request->user(), $request->validated());

        return ResponseHelper::success(
            message: 'Order created successfully',
            data: new OrderResource($order),
            status: 201,
        );
    }

    public function index(Request $request): JsonResponse
    {
        $orders = $this->orderService->paginateOrdesCustomer(
            $request->user(),
            $request->query('status'),
            $this->perPage($request),
        );

        return ResponseHelper::paginated($orders, OrderResource::class, 'Orders retrieved successfully');
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        return ResponseHelper::success(
            message: 'Order retrieved successfully',
            data: new OrderResource($this->orderService->findById($order->id, $request->user())),
        );
    }

    public function cancel(CancelOrderRequest $request, Order $order): JsonResponse
    {
        $order = $this->orderService->cancelOrder(
            $order,
            (string) ($request->validated('reason') ?? ''),
            $request->user(),
        );

        return ResponseHelper::success(
            message: 'Order cancelled successfully',
            data: new OrderResource($order),
        );
    }

    public function history(Request $request, Order $order): JsonResponse
    {
        return ResponseHelper::success(
            message: 'Order history retrieved successfully',
            data: OrderStatusHistoryResource::collection(
                $this->historyService->getByOrders($order, $request->user())
            ),
        );
    }

    public function indexAdmin(Request $request): JsonResponse
    {
        Gate::authorize('viewAnyOrderAdmin', Order::class);

        $orders = $this->orderService->paginateOrdersByAdmin(
            $request->only(['search', 'user', 'status']),
            $this->perPage($request),
        );

        return ResponseHelper::paginated($orders, OrderResource::class, 'Orders retrieved successfully');
    }

    private function perPage(Request $request): int
    {
        return min(max((int) $request->query('per_page', 10), 1), 50);
    }
}
