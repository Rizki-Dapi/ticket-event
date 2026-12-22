<?php

use App\Models\User;

it('returns the event report in the resource format', function () {
    [$organizer, $event, $ticketType] = publishedEventWithTickets(quota: 10, price: 100);
    paidOrder(User::factory()->create(), $ticketType, 2);

    $response = actingAsApi($organizer)->getJson("/api/reports/events/{$event->id}")
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'data' => [
                'event_id',
                'summary' => ['sold', 'reserved', 'available', 'revenue', 'refunded_amount', 'unmet_demand_users', 'unmet_demand_quantity'],
                'tickets' => ['*' => ['ticket_type_id', 'ticket_type_name', 'quota', 'sold', 'available', 'revenue']],
            ],
        ])
        ->assertJsonPath('data.event_id', $event->id);

    expect($response->json('data.summary.sold'))->toBe(2)
        ->and($response->json('data.tickets'))->toHaveCount(1);
});

it('returns the stock rejection reports in the resource format', function () {
    [$organizer, $event, $ticketType] = publishedEventWithTickets();

    actingAsApi($organizer)->getJson("/api/reports/events/{$event->id}/stock-rejections")
        ->assertOk()
        ->assertJsonStructure(['message', 'data']);

    actingAsApi($organizer)->getJson("/api/reports/ticket-types/{$ticketType->id}/stock-rejections")
        ->assertOk()
        ->assertJsonStructure(['message', 'data']);
});

it('forbids customers and other organizers from reading a report', function () {
    [, $event] = publishedEventWithTickets();

    // Unauthenticated request first: actingAsApi() keeps its Authorization header for the rest of the test.
    $this->getJson("/api/reports/events/{$event->id}")->assertUnauthorized();

    foreach ([User::factory()->create(), User::factory()->organizer()->create()] as $user) {
        actingAsApi($user)->getJson("/api/reports/events/{$event->id}")->assertForbidden();
    }
});

it('returns 404 for a report of an event that does not exist', function () {
    actingAsApi(User::factory()->organizer()->create())->getJson('/api/reports/events/999999')->assertNotFound();
});
