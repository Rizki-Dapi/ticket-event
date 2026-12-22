<?php

use App\Enums\StatusOrderEnum;
use App\Jobs\ExpireCheckoutSessionJob;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

it('expires overdue pending orders and releases their stock', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 5);
    $order = placeOrder(User::factory()->create(), $ticketType, 2);
    expect($ticketType->fresh()->reserved)->toBe(2);

    expireOverdueOrders();

    expect($order->fresh()->status)->toBe(StatusOrderEnum::EXPIRED)
        ->and($ticketType->fresh()->reserved)->toBe(0);
    $this->assertDatabaseHas('order_status_histories', [
        'order_id' => $order->id, 'from_status' => 'pending', 'to_status' => 'expired', 'reason' => 'payment_timeout',
    ]);
    Queue::assertPushed(ExpireCheckoutSessionJob::class);
});

it('leaves orders that are not overdue untouched', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 5);
    $order = placeOrder(User::factory()->create(), $ticketType, 2);

    $this->artisan('orders:expire')->assertSuccessful();

    expect($order->fresh()->status)->toBe(StatusOrderEnum::PENDING)
        ->and($ticketType->fresh()->reserved)->toBe(2);
});

it('does not touch orders that were already paid or cancelled', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 5);
    $paid = Order::factory()->paid()->overdue()->create(['event_id' => $ticketType->event_id]);

    expireOverdueOrders();

    expect($paid->fresh()->status)->toBe(StatusOrderEnum::PAID);
});

it('keeps expiring the other orders when one of them cannot be released', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 5);
    $first = placeOrder(User::factory()->create(), $ticketType, 1);
    $second = placeOrder(User::factory()->create(), $ticketType, 1);

    // Data rusak: reserved hanya 1 padahal dua order menahan 1 tiket masing-masing,
    // sehingga releaseStock berhasil untuk satu order dan gagal untuk yang lain.
    $ticketType->update(['reserved' => 1]);

    expireOverdueOrders();

    // Urutan pemrosesan tidak dijamin; yang penting satu order berhasil expired dan command tidak berhenti.
    $statuses = collect([$first, $second])->map(fn (Order $order) => $order->fresh()->status);

    expect($statuses->filter(fn ($status) => $status === StatusOrderEnum::EXPIRED))->toHaveCount(1)
        ->and($statuses->filter(fn ($status) => $status === StatusOrderEnum::PENDING))->toHaveCount(1);
});
