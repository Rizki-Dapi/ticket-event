<?php

use App\Enums\StatusOrderEnum;
use App\Models\Event;
use App\Models\Order;
use App\Models\StockRejection;
use App\Models\TicketType;
use App\Models\User;

function orderBody(TicketType $ticketType, int $quantity = 1, string $key = 'key-1'): array
{
    return [
        'event_id' => $ticketType->event_id,
        'idempotency_key' => $key,
        'items' => [['ticket_type_id' => $ticketType->id, 'quantity' => $quantity]],
    ];
}

it('creates a pending order and reserves the stock', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 10, price: 150);
    $customer = User::factory()->create();

    actingAsApi($customer)->postJson('/api/orders', orderBody($ticketType, 2))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');

    $ticketType->refresh();
    expect($ticketType->reserved)->toBe(2)->and($ticketType->sold)->toBe(0);
    $this->assertDatabaseHas('orders', ['user_id' => $customer->id, 'event_id' => $ticketType->event_id, 'status' => 'pending']);
    $this->assertDatabaseHas('order_items', ['ticket_type_id' => $ticketType->id, 'quantity' => 2]);
});

it('accepts the idempotency key from the header', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $body = orderBody($ticketType);
    unset($body['idempotency_key']);

    actingAsApi(User::factory()->create())
        ->postJson('/api/orders', $body, ['Idempotency-Key' => 'from-header'])
        ->assertCreated();

    $this->assertDatabaseHas('orders', ['idempotency_key' => 'from-header']);
});

it('requires authentication and a customer role', function () {
    [$organizer, , $ticketType] = publishedEventWithTickets();

    $this->postJson('/api/orders', orderBody($ticketType))->assertUnauthorized();
    actingAsApi($organizer)->postJson('/api/orders', orderBody($ticketType))->assertForbidden();
});

it('rejects the order and records the unmet demand when the stock is exhausted', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 1);
    $first = User::factory()->create();
    $second = User::factory()->create();

    actingAsApi($first)->postJson('/api/orders', orderBody($ticketType, 1, 'a'))->assertCreated();
    actingAsApi($second)->postJson('/api/orders', orderBody($ticketType, 1, 'b'))->assertStatus(422);

    // Penolakan dicatat DI LUAR transaksi yang di-rollback, jadi barisnya tetap ada.
    $this->assertDatabaseHas('stock_rejections', [
        'ticket_type_id' => $ticketType->id,
        'user_id' => $second->id,
        'requested_quantity' => 1,
    ]);
    expect(StockRejection::count())->toBe(1)
        ->and(Order::count())->toBe(1)                       // order yang ditolak tidak tersimpan
        ->and($ticketType->fresh()->reserved)->toBe(1);      // stok tidak berubah
});

it('never reserves more than the quota across many buyers', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 3);

    foreach (range(1, 6) as $i) {
        actingAsApi(User::factory()->create())->postJson('/api/orders', orderBody($ticketType, 1, "k-{$i}"));
    }

    expect($ticketType->fresh()->reserved)->toBe(3)
        ->and(Order::count())->toBe(3)
        ->and(StockRejection::count())->toBe(3);
});

it('returns the same order for a repeated idempotency key and keeps the stock reserved once', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 10);
    $customer = User::factory()->create();

    $first = actingAsApi($customer)->postJson('/api/orders', orderBody($ticketType, 2, 'same'))->assertCreated();
    $second = actingAsApi($customer)->postJson('/api/orders', orderBody($ticketType, 2, 'same'))->assertCreated();

    expect($second->json('data.order_code'))->toBe($first->json('data.order_code'))
        ->and(Order::count())->toBe(1)
        ->and($ticketType->fresh()->reserved)->toBe(2);
});

it('rejects an idempotency key that was used with a different payload', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 10);
    $customer = User::factory()->create();

    actingAsApi($customer)->postJson('/api/orders', orderBody($ticketType, 2, 'same'))->assertCreated();
    actingAsApi($customer)->postJson('/api/orders', orderBody($ticketType, 3, 'same'))->assertStatus(422);

    expect($ticketType->fresh()->reserved)->toBe(2);
});

it('refuses to sell outside the sales period or for an unpublished event', function () {
    $closed = TicketType::factory()->for(Event::factory()->salesClosed())->create();
    $draft = TicketType::factory()->for(Event::factory()->draft())->create();
    $customer = User::factory()->create();

    actingAsApi($customer)->postJson('/api/orders', orderBody($closed, 1, 'c'))->assertStatus(422);
    actingAsApi($customer)->postJson('/api/orders', orderBody($draft, 1, 'd'))->assertStatus(422);

    expect(Order::count())->toBe(0);
});

it('refuses a ticket type that is in maintenance or above the per order limit', function () {
    $event = Event::factory()->create();
    $paused = TicketType::factory()->for($event)->maintenance()->create();
    $limited = TicketType::factory()->for($event)->quota(50)->create(['max_per_order' => 4]);
    $customer = User::factory()->create();

    actingAsApi($customer)->postJson('/api/orders', orderBody($paused, 1, 'p'))->assertStatus(422);
    actingAsApi($customer)->postJson('/api/orders', orderBody($limited, 5, 'l'))->assertStatus(422);

    expect($limited->fresh()->reserved)->toBe(0);
});

it('rejects ticket types that belong to another event', function () {
    [, $event] = publishedEventWithTickets();
    [, , $foreign] = publishedEventWithTickets();

    actingAsApi(User::factory()->create())->postJson('/api/orders', [
        'event_id' => $event->id,
        'idempotency_key' => 'x',
        'items' => [['ticket_type_id' => $foreign->id, 'quantity' => 1]],
    ])->assertStatus(422);
});

it('validates the order payload', function () {
    actingAsApi(User::factory()->create())->postJson('/api/orders', [
        'event_id' => 999999,
        'items' => [],
    ])->assertStatus(422);
});

// ------------------------------------------------------------------ baca & batalkan

it('lists only the orders of the logged in customer', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 10);
    $mine = User::factory()->create();
    $other = User::factory()->create();
    placeOrder($mine, $ticketType);
    placeOrder($other, $ticketType);

    actingAsApi($mine)->getJson('/api/orders')->assertOk()->assertJsonCount(1, 'data');
});

it('does not let a customer read or cancel someone elses order', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $order = placeOrder(User::factory()->create(), $ticketType);
    $intruder = User::factory()->create();

    actingAsApi($intruder)->getJson("/api/orders/{$order->id}")->assertForbidden();
    actingAsApi($intruder)->postJson("/api/orders/{$order->id}/cancel")->assertForbidden();

    expect($order->fresh()->status)->toBe(StatusOrderEnum::PENDING)
        ->and($ticketType->fresh()->reserved)->toBe(1);
});

it('shows an order with its history to the owner', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    $order = placeOrder($customer, $ticketType);

    actingAsApi($customer)->getJson("/api/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('data.order_code', $order->order_code);

    $history = actingAsApi($customer)->getJson("/api/orders/{$order->id}/history")->assertOk();
    expect($history->json('data'))->not->toBeEmpty();
});

it('cancels a pending order and releases the reserved stock', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 5);
    $customer = User::factory()->create();
    $order = placeOrder($customer, $ticketType, 3);
    expect($ticketType->fresh()->reserved)->toBe(3);

    actingAsApi($customer)->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'Changed my mind'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    expect($ticketType->fresh()->reserved)->toBe(0);
    $this->assertDatabaseHas('order_status_histories', [
        'order_id' => $order->id, 'from_status' => 'pending', 'to_status' => 'cancelled',
    ]);
});

it('refuses to cancel an order that is not pending', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    $order = placeOrder($customer, $ticketType);
    $order->update(['status' => StatusOrderEnum::PAID]);

    actingAsApi($customer)->postJson("/api/orders/{$order->id}/cancel")->assertStatus(409);
});

it('lets only admins list every order', function () {
    [, , $ticketType] = publishedEventWithTickets();
    placeOrder(User::factory()->create(), $ticketType);
    placeOrder(User::factory()->create(), $ticketType);

    actingAsApi(User::factory()->admin()->create())->getJson('/api/admin/orders')
        ->assertOk()
        ->assertJsonCount(2, 'data');
    actingAsApi(User::factory()->create())->getJson('/api/admin/orders')->assertForbidden();
});
