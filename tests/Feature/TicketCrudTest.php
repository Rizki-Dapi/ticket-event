<?php

use App\Models\Ticket;
use App\Models\User;

const TICKET_CRUD_STRUCTURE = ['id', 'ticket_code', 'status', 'checked_in_at'];

it('lists my tickets in the resource format', function () {
    [,, $ticketType] = publishedEventWithTickets(quota: 10);
    $customer = User::factory()->create();
    paidOrder($customer, $ticketType, 2);
    paidOrder(User::factory()->create(), $ticketType, 1);   // someone else's tickets

    $response = actingAsApi($customer)->getJson('/api/tickets')
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['*' => TICKET_CRUD_STRUCTURE]])
        ->assertJsonCount(2, 'data');

    expect(collect($response->json('data'))->pluck('status')->unique()->all())->toBe(['issued'])
        ->and(collect($response->json('data'))->pluck('checked_in_at')->filter()->all())->toBe([]);
});

it('shows one of my tickets', function () {
    [,, $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    [$order] = paidOrder($customer, $ticketType, 1);
    $ticket = Ticket::where('order_id', $order->id)->firstOrFail();

    actingAsApi($customer)->getJson("/api/tickets/{$ticket->id}")
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => TICKET_CRUD_STRUCTURE])
        ->assertJsonPath('data.id', $ticket->id)
        ->assertJsonPath('data.ticket_code', $ticket->ticket_code);
});

it('does not show a ticket of another customer and returns 404 for an unknown ticket', function () {
    [,, $ticketType] = publishedEventWithTickets();
    [$order] = paidOrder(User::factory()->create(), $ticketType, 1);
    $ticket = Ticket::where('order_id', $order->id)->firstOrFail();
    $stranger = User::factory()->create();

    actingAsApi($stranger)->getJson("/api/tickets/{$ticket->id}")->assertForbidden();
    actingAsApi($stranger)->getJson('/api/tickets/999999')->assertNotFound();
});

it('lists the tickets of one order', function () {
    [,, $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    [$order] = paidOrder($customer, $ticketType, 3);

    actingAsApi($customer)->getJson("/api/orders/{$order->id}/tickets")
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['*' => TICKET_CRUD_STRUCTURE]])
        ->assertJsonCount(3, 'data');
});

it('does not list the tickets of another customers order', function () {
    [,, $ticketType] = publishedEventWithTickets();
    [$order] = paidOrder(User::factory()->create(), $ticketType, 1);

    actingAsApi(User::factory()->create())->getJson("/api/orders/{$order->id}/tickets")->assertForbidden();
});

it('has no tickets for an order that is not paid yet', function () {
    [,, $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    $order = placeOrder($customer, $ticketType, 1);

    actingAsApi($customer)->getJson("/api/orders/{$order->id}/tickets")
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('checks a ticket in at the gate and returns the ticket resource', function () {
    [$organizer,, $ticketType] = publishedEventWithTickets();
    [$order] = paidOrder(User::factory()->create(), $ticketType, 1);
    $ticket = Ticket::where('order_id', $order->id)->firstOrFail();

    actingAsApi($organizer)->postJson('/api/organizer/tickets/validate', ['ticket_code' => $ticket->ticket_code])
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => TICKET_CRUD_STRUCTURE])
        ->assertJsonPath('message', 'Ticket validated successfully')
        ->assertJsonPath('data.status', 'checked_in');

    expect($ticket->fresh()->checked_in_at)->not->toBeNull();
});

it('validates the ticket validation payload', function () {
    actingAsApi(User::factory()->organizer()->create())
        ->postJson('/api/organizer/tickets/validate', [])
        ->assertStatus(422)
        ->assertJsonStructure(['error', 'message' => ['ticket_code']]);
});

it('requires authentication for ticket endpoints', function () {
    [,, $ticketType] = publishedEventWithTickets();
    [$order] = paidOrder(User::factory()->create(), $ticketType, 1);
    $ticket = Ticket::where('order_id', $order->id)->firstOrFail();

    // Use a real ticket id: route model binding runs before authentication, so an unknown id would be a 404.
    $this->getJson('/api/tickets')->assertUnauthorized();
    $this->getJson("/api/tickets/{$ticket->id}")->assertUnauthorized();
    $this->postJson('/api/organizer/tickets/validate', ['ticket_code' => 'X'])->assertUnauthorized();
});
