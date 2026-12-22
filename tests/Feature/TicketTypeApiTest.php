<?php

use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;

if (! defined('TICKET_TYPE_CRUD_STRUCTURE')) {
    define('TICKET_TYPE_CRUD_STRUCTURE', [
        'id',
        'name',
        'price',
        'quota',
        'reserved',
        'sold',
        'available',
        'max_per_order',
        'status',
    ]);
}

it('creates a ticket type in the resource format', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->ownedBy($organizer)->create();

    $response = actingAsApi($organizer)->postJson("/api/organizer/events/{$event->id}/ticket-types", [
        'name' => 'VIP',
        'price' => 150000,
        'quota' => 100,
        'max_per_order' => 5,
    ])
        ->assertCreated()
        ->assertJsonStructure(['message', 'data' => TICKET_TYPE_CRUD_STRUCTURE])
        ->assertJsonPath('message', 'Ticket type created successfully')
        ->assertJsonPath('data.name', 'VIP')
        ->assertJsonPath('data.quota', 100)
        ->assertJsonPath('data.reserved', 0)
        ->assertJsonPath('data.sold', 0)
        ->assertJsonPath('data.available', 100)
        ->assertJsonPath('data.max_per_order', 5)
        ->assertJsonPath('data.status', 'active');

    expect((float) $response->json('data.price'))->toBe(150000.0);

    $this->assertDatabaseHas('ticket_types', ['event_id' => $event->id, 'name' => 'VIP', 'quota' => 100]);
});

it('validates the ticket type payload', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->ownedBy($organizer)->create();

    actingAsApi($organizer)->postJson("/api/organizer/events/{$event->id}/ticket-types", [])
        ->assertStatus(422)
        ->assertJsonStructure(['error', 'message' => ['name', 'price', 'quota']]);

    actingAsApi($organizer)->postJson("/api/organizer/events/{$event->id}/ticket-types", [
        'name' => 'Bad',
        'price' => -1,
        'quota' => 0,
        'max_per_order' => 21,
    ])->assertStatus(422)->assertJsonStructure(['message' => ['price', 'quota', 'max_per_order']]);

    $this->assertDatabaseCount('ticket_types', 0);
});

it('lists the ticket types of an own event', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->ownedBy($organizer)->create();
    TicketType::factory()->for($event)->count(2)->create();
    TicketType::factory()->for($event)->maintenance()->create();

    actingAsApi($organizer)->getJson("/api/organizer/events/{$event->id}/ticket-types")
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['*' => TICKET_TYPE_CRUD_STRUCTURE]])
        ->assertJsonCount(3, 'data');
});

it('lists the available ticket types of a published event for the public', function () {
    $event = Event::factory()->create();
    TicketType::factory()->for($event)->quota(10)->withStock(reserved: 3, sold: 2)->create();

    $response = $this->getJson("/api/events/{$event->slug}/ticket-types")
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['*' => TICKET_TYPE_CRUD_STRUCTURE]])
        ->assertJsonCount(1, 'data');

    expect($response->json('data.0.available'))->toBe(5);
});

it('updates a ticket type', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->ownedBy($organizer)->create();
    $ticketType = TicketType::factory()->for($event)->create();

    $response = actingAsApi($organizer)->patchJson("/api/organizer/ticket-types/{$ticketType->id}", [
        'name' => 'VIP Plus',
        'price' => 250000,
        'quota' => 40,
    ])
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => TICKET_TYPE_CRUD_STRUCTURE])
        ->assertJsonPath('data.name', 'VIP Plus')
        ->assertJsonPath('data.quota', 40);

    expect((float) $response->json('data.price'))->toBe(250000.0);

    $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id, 'name' => 'VIP Plus', 'quota' => 40]);
});

it('validates a ticket type update', function () {
    $organizer = User::factory()->organizer()->create();
    $ticketType = TicketType::factory()->for(Event::factory()->ownedBy($organizer))->create();

    actingAsApi($organizer)->patchJson("/api/organizer/ticket-types/{$ticketType->id}", ['price' => -5])
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['price']]);
});

it('puts an active ticket type into maintenance and refuses to do it twice', function () {
    $organizer = User::factory()->organizer()->create();
    $ticketType = TicketType::factory()->for(Event::factory()->ownedBy($organizer))->create();

    actingAsApi($organizer)->postJson("/api/organizer/ticket-types/{$ticketType->id}/maintenance")
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => TICKET_TYPE_CRUD_STRUCTURE])
        ->assertJsonPath('data.status', 'maintenance');

    // The endpoint only moves an *active* ticket type to maintenance; it is not a toggle.
    actingAsApi($organizer)->postJson("/api/organizer/ticket-types/{$ticketType->id}/maintenance")
        ->assertStatus(409);

    expect($ticketType->fresh()->status->value)->toBe('maintenance');
});

it('lets an admin cancel a ticket type that is in maintenance', function () {
    $organizer = User::factory()->organizer()->create();
    $admin = User::factory()->admin()->create();
    $ticketType = TicketType::factory()->for(Event::factory()->ownedBy($organizer))->maintenance()->create();

    actingAsApi($admin)->postJson("/api/admin/ticket-types/{$ticketType->id}/cancel")
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => TICKET_TYPE_CRUD_STRUCTURE])
        ->assertJsonPath('data.status', 'cancelled');
});

it('forbids other organizers and customers from managing a ticket type', function () {
    $event = Event::factory()->create();
    $ticketType = TicketType::factory()->for($event)->create();

    foreach ([User::factory()->organizer()->create(), User::factory()->create()] as $user) {
        actingAsApi($user)->patchJson("/api/organizer/ticket-types/{$ticketType->id}", ['name' => 'Hacked'])->assertForbidden();
        actingAsApi($user)->postJson("/api/organizer/ticket-types/{$ticketType->id}/maintenance")->assertForbidden();
        actingAsApi($user)->postJson("/api/organizer/events/{$event->id}/ticket-types", [
            'name' => 'Hacked',
            'price' => 1,
            'quota' => 1,
        ])->assertForbidden();
    }

    $this->assertDatabaseMissing('ticket_types', ['name' => 'Hacked']);
});

it('returns 404 for a ticket type that does not exist', function () {
    $organizer = User::factory()->organizer()->create();

    actingAsApi($organizer)->patchJson('/api/organizer/ticket-types/999999', ['name' => 'X'])->assertNotFound();
    actingAsApi($organizer)->postJson('/api/organizer/ticket-types/999999/maintenance')->assertNotFound();
});
