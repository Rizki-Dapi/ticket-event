<?php

namespace App\Services\Order;

use App\Enums\StatusEventEnum;
use App\Enums\StatusOrderEnum;
use App\Enums\StatusTicketTypeEnum;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\OwnerException;
use App\Models\Event;
use App\Models\Order;
use App\Models\TicketType;
use App\Models\User;
use App\Repositories\Interfaces\Catalog\EventRepositoryInterface;
use App\Repositories\Interfaces\Catalog\TicketTypeRepositoryInterface;
use App\Repositories\Interfaces\Order\OrderItemRepositoryInterface;
use App\Repositories\Interfaces\Order\OrderRepositoryInterface;
use App\Repositories\Interfaces\Order\OrderStatusHistoryRepositoryInterface;
use App\Repositories\Interfaces\Payment\PaymentRepositoryInterface;
use App\Repositories\Interfaces\Stock\StockRejectionRepositoryInterface;
use App\Repositories\Interfaces\Stock\StockRepositoryInterface;
use App\Services\Payment\StripePaymentService;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OrderService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderItemRepositoryInterface $orderItemRepository,
        private readonly OrderStatusHistoryRepositoryInterface $orderStatusHistoryRepository,
        private readonly EventRepositoryInterface $eventRepository,
        private readonly TicketTypeRepositoryInterface $ticketTypeRepository,
        private readonly StockRejectionRepositoryInterface $stockRejectionRepository,
        private readonly StockRepositoryInterface $stockRepository,
        private readonly PaymentRepositoryInterface $paymentRepository,
        private readonly StripePaymentService $stripePaymentService,
    ) {}

    public function createOrder(User $user, array $data): Order
    {
        $items = $this->normalizeItems($data['items'] ?? []);
        $eventId = (int) $data['event_id'];
        $idempotencyKey = $data['idempotency_key'];

        $existing = $this->orderRepository->findByUserAndIdempotencyKey($user->id, $idempotencyKey);

        if ($existing) {
            return $this->resolveExistingOrder($existing, $items, $eventId);
        }

        $stockRejection = null;

        try {
            return DB::transaction(function () use ($user, $eventId, $idempotencyKey, $items, &$stockRejection) {
                $existing = $this->orderRepository->findByUserAndIdempotencyKey($user->id, $idempotencyKey);

                if ($existing) {
                    return $this->resolveExistingOrder($existing, $items, $eventId);
                }

                $event = $this->eventRepository->findByIdForShareLock($eventId);

                $this->validateEventForCheckout($event);

                $ticketTypes = [];
                $ticketTypeIds = array_column($items, 'ticket_type_id');

                sort($ticketTypeIds);

                foreach ($ticketTypeIds as $ticketTypeId) {
                    $ticketType = $this->ticketTypeRepository->findById($ticketTypeId);

                    if (! $ticketType || (int) $ticketType->event_id !== $event->id) {
                        throw ValidationException::withMessages([
                            'items' => 'All ticket types must belong to the selected event.',
                        ]);
                    }

                    $this->validateTicketType($ticketType);

                    $ticketTypes[$ticketTypeId] = $ticketType;
                }

                foreach ($items as $item) {
                    $ticketType = $ticketTypes[$item['ticket_type_id']];

                    if ($item['quantity'] > (int) $ticketType->max_per_order) {
                        throw ValidationException::withMessages([
                            'items' => "You may order at most {$ticketType->max_per_order} {$ticketType->name} tickets per order.",
                        ]);
                    }
                }

                $totalCents = 0;
                $orderItemsData = [];

                foreach ($items as $item) {
                    $ticketType = $ticketTypes[$item['ticket_type_id']];

                    $available = (int) $ticketType->quota
                        - (int) $ticketType->reserved
                        - (int) $ticketType->sold;

                    if ($available < $item['quantity']) {
                        $stockRejection = [
                            'ticket_type_id' => $ticketType->id,
                            'user_id' => $user->id,
                            'requested_quantity' => $item['quantity'],
                            'available_at_request' => max(0, $available),
                        ];

                        throw new InsufficientStockException($ticketType, $item['quantity']);
                    }

                    $unitPriceCents = $this->toCents((string) $ticketType->price);

                    $subtotalCents = $unitPriceCents * $item['quantity'];

                    $totalCents += $subtotalCents;

                    $orderItemsData[] = [
                        'ticket_type_id' => $ticketType->id,
                        'quantity' => $item['quantity'],
                        'unit_price' => number_format(
                            $unitPriceCents / 100,
                            2,
                            '.',
                            ''
                        ),
                        'subtotal' => number_format(
                            $subtotalCents / 100,
                            2,
                            '.',
                            ''
                        ),
                    ];
                }

                foreach ($items as $item) {
                    $reserved = $this->stockRepository->reserveStock(
                        $item['ticket_type_id'],
                        $item['quantity']
                    );

                    if (! $reserved) {
                        $ticketType = $ticketTypes[$item['ticket_type_id']];

                        $available = max(
                            0,
                            (int) $ticketType->quota
                                - (int) $ticketType->reserved
                                - (int) $ticketType->sold
                        );

                        $stockRejection = [
                            'ticket_type_id' => $ticketType->id,
                            'user_id' => $user->id,
                            'requested_quantity' => $item['quantity'],
                            'available_at_request' => $available,
                        ];

                        throw new InsufficientStockException($ticketType, $item['quantity']);
                    }
                }

                $order = $this->orderRepository->create([
                    'order_code' => 'ORD-'.Str::uuid(),
                    'user_id' => $user->id,
                    'event_id' => $event->id,
                    'status' => StatusOrderEnum::PENDING,
                    'total_amount' => number_format(
                        $totalCents / 100,
                        2,
                        '.',
                        ''
                    ),
                    'expires_at' => now()->addMinutes(
                        (int) config('ticketing.order_ttl_minutes')
                    ),
                    'idempotency_key' => $idempotencyKey,
                ]);

                $this->orderItemRepository->createMany($order, $orderItemsData);

                $this->orderStatusHistoryRepository->create([
                    'order_id' => $order->id,
                    'from_status' => null,
                    'to_status' => StatusOrderEnum::PENDING,
                    'reason' => null,
                ]);

                return $order->load(['items.ticketType', 'event', 'user']);
            });
        } catch (InsufficientStockException $exception) {
            if ($stockRejection !== null) {
                $this->stockRejectionRepository->create($stockRejection);
            }

            throw ValidationException::withMessages(['items' => $exception->getMessage()]);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                $existing = $this->orderRepository->findByUserAndIdempotencyKey($user->id, $idempotencyKey);

                if ($existing) {
                    return $this->resolveExistingOrder($existing, $items, $eventId);
                }
            }

            throw $exception;
        }
    }

    public function findById(int $orderId, User $user): Order
    {
        $order = $this->orderRepository->findById($orderId)
            ?? throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);

        if ($order->user_id !== $user->id) {
            throw new OwnerException(
                'You cannot see this order, because is not your order.'
            );
        }

        return $order->load(['items.ticketType', 'event', 'user']);
    }

    public function paginateOrdesCustomer(User $user, ?string $status, int $perPage = 10): LengthAwarePaginator
    {
        $order = $this->orderRepository->paginateOrderByCustomer(
            $user,
            $status !== null && $status !== '' ? [$status] : null,
            $perPage
        );

        $order->getCollection()->load(['user', 'event']);

        return $order;
    }

    public function paginateOrdersByAdmin(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $order = $this->orderRepository->paginateOrderByAdmin($filters, $perPage);

        $order->getCollection()->load(['user', 'event']);

        return $order;
    }

    public function getExpireOrders(int $limit = 100)
    {
        return $this->orderRepository->getExpiredPendingOrders($limit);
    }

    public function cancelOrder(Order $order, string $reason, User $user): Order
    {
        return DB::transaction(function () use ($order, $reason, $user) {
            $lockOrder = $this->orderRepository->findByIdWithItemsForUpdate($order->id);

            if ($lockOrder->user_id !== $user->id) {
                throw new OwnerException(
                    'You cannot cancel an order that does not belong to you.'
                );
            }

            if ($lockOrder->status !== StatusOrderEnum::PENDING) {
                throw new DomainException(
                    'Only Pending order can be cancel.'
                );
            }

            $fromStatus = $lockOrder->status;

            foreach ($lockOrder->items as $item) {
                $released = $this->stockRepository->releaseStock($item->ticket_type_id, $item->quantity);

                if (! $released) {
                    throw new RuntimeException(
                        "Failed to release stock for order {$lockOrder->order_code}."
                    );
                }
            }

            $this->orderRepository->updateStatus($lockOrder, StatusOrderEnum::CANCELLED);

            if (trim($reason) !== '') {
                $this->orderRepository->updateCancelReason($lockOrder, $reason);
            }

            $this->orderStatusHistoryRepository->create([
                'order_id' => $lockOrder->id,
                'from_status' => $fromStatus,
                'to_status' => StatusOrderEnum::CANCELLED,
                'reason' => $reason,
            ]);

            $payment = $this->paymentRepository->findPendingByOrderId($lockOrder->id);

            if ($payment) {
                DB::afterCommit(function () use ($payment) {
                    $this->stripePaymentService->expireCheckout($payment);
                });
            }

            return $lockOrder->refresh();
        });
    }

    private function validateEventForCheckout(Event $event): void
    {
        if ($event->status !== StatusEventEnum::PUBLISHED) {
            throw ValidationException::withMessages([
                'event_id' => 'This Event is not available for checkout.',
            ]);
        }

        if (
            ! $event->sales_start_at
            || ! $event->sales_end_at
            || now()->lt($event->sales_start_at)
            || now()->gte($event->sales_end_at)
        ) {
            throw ValidationException::withMessages([
                'event_id' => 'The event sales period is not active.',
            ]);
        }
    }

    private function validateTicketType(TicketType $ticketType): void
    {
        if ($ticketType->status !== StatusTicketTypeEnum::ACTIVE) {
            throw ValidationException::withMessages([
                'items' => 'One or more ticket are not available.',
            ]);
        }
    }

    private function normalizeItems(array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'At least one ticket is required.',
            ]);
        }

        $normalize = [];
        $seen = [];

        foreach ($items as $item) {
            $ticketTypeId = (int) ($item['ticket_type_id'] ?? 0);
            $quantity = (int) ($item['quantity'] ?? 0);

            if ($ticketTypeId < 1 || $quantity < 1) {
                throw ValidationException::withMessages([
                    'items' => 'Each item must have a valid ticket and quantity.',
                ]);
            }

            if (isset($seen[$ticketTypeId])) {
                throw ValidationException::withMessages([
                    'items' => 'Each ticket may only appear once.',
                ]);
            }

            $seen[$ticketTypeId] = true;

            $normalize[] = [
                'ticket_type_id' => $ticketTypeId,
                'quantity' => $quantity,
            ];
        }

        usort(
            $normalize,
            fn (array $a, array $b) => $a['ticket_type_id'] <=> $b['ticket_type_id']
        );

        return $normalize;
    }

    private function resolveExistingOrder(Order $existing, array $requestItems, int $eventId): Order
    {
        $existing->loadMissing('items');

        $existingItems = $existing->items
            ->map(fn ($item) => [
                'ticket_type_id' => (int) $item->ticket_type_id,
                'quantity' => (int) $item->quantity,
            ])
            ->sortBy('ticket_type_id')
            ->values()
            ->all();

        if (
            (int) $existing->event_id !== $eventId ||
            $existingItems !== $requestItems
        ) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This idempotency key has already been used with a different checkout payload.',
            ]);
        }

        return $existing->load(['items', 'event']);
    }

    private function toCents(string $amount): int
    {
        $amount = number_format((float) $amount, 2, '.', '');
        [$whole, $fraction] = explode('.', $amount);

        return ((int) $whole * 100) + (int) $fraction;
    }
}
