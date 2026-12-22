<?php

use App\Enums\StatusOrderEnum;
use App\Models\User;

it('lists only the tickets of the logged in customer', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 10);
    $mine = User::factory()->create();
    paidOrder($mine, $ticketType, 2);
    paidOrder(User::factory()->create(), $ticketType, 1);

    $response = actingAsApi($mine)->getJson('/api/tickets')->assertOk();

    expect($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0.ticket_code'))->not->toBeEmpty()
        ->and($response->json('data.0.id'))->not->toBeNull();
});

it('does not show a ticket or the tickets of an order to someone else', function () {
    [, , $ticketType] = publishedEventWithTickets();
    [$order] = paidOrder(User::factory()->create(), $ticketType, 1);
    $ticketId = $order->tickets()->value('id');
    $intruder = User::factory()->create();

    actingAsApi($intruder)->getJson("/api/tickets/{$ticketId}")->assertForbidden();
    actingAsApi($intruder)->getJson("/api/orders/{$order->id}/tickets")->assertForbidden();
});

it('shows the tickets of an order to its owner', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    [$order] = paidOrder($customer, $ticketType, 2);

    actingAsApi($customer)->getJson("/api/orders/{$order->id}/tickets")->assertOk()->assertJsonCount(2, 'data');
});

// ------------------------------------------------------------------ check-in

it('lets the organizer of the event check a ticket in, only once', function () {
    [$organizer, , $ticketType] = publishedEventWithTickets();
    [$order] = paidOrder(User::factory()->create(), $ticketType, 1);
    $code = $order->tickets()->value('ticket_code');

    actingAsApi($organizer)->postJson('/api/organizer/tickets/validate', ['ticket_code' => $code])
        ->assertOk()
        ->assertJsonPath('data.status', 'checked_in');

    actingAsApi($organizer)->postJson('/api/organizer/tickets/validate', ['ticket_code' => $code])
        ->assertStatus(409);   // sudah dipakai
});

it('does not let another organizer or a customer check a ticket in', function () {
    [, , $ticketType] = publishedEventWithTickets();
    [$order] = paidOrder(User::factory()->create(), $ticketType, 1);
    $code = $order->tickets()->value('ticket_code');

    actingAsApi(User::factory()->organizer()->create())
        ->postJson('/api/organizer/tickets/validate', ['ticket_code' => $code])->assertForbidden();
    actingAsApi(User::factory()->create())
        ->postJson('/api/organizer/tickets/validate', ['ticket_code' => $code])->assertForbidden();

    expect($order->tickets()->value('status'))->toBe(StatusOrderEnum::ISSUED);
});

it('refuses to check in a refunded ticket and an unknown code', function () {
    [$organizer, , $ticketType] = publishedEventWithTickets();
    [$order] = paidOrder(User::factory()->create(), $ticketType, 1);
    $ticket = $order->tickets()->firstOrFail();
    $ticket->update(['status' => StatusOrderEnum::REFUNDED]);

    actingAsApi($organizer)->postJson('/api/organizer/tickets/validate', ['ticket_code' => $ticket->ticket_code])
        ->assertStatus(409);
    actingAsApi($organizer)->postJson('/api/organizer/tickets/validate', ['ticket_code' => 'NOPE'])
        ->assertNotFound();
});
