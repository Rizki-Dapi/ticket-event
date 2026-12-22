<?php

use App\Models\Category;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;

const EVENT_CRUD_STRUCTURE = [
    'id',
    'title',
    'slug',
    'description',
    'venue_name',
    'city',
    'address',
    'starts_at',
    'sales_start_at',
    'sales_end_at',
    'status',
    'created_at',
];
const EVENT_CRUD_META = ['current_page', 'per_page', 'total', 'last_page'];

function eventCrudPayload(Category $category, array $overrides = []): array
{
    return array_merge([
        'category_id' => $category->id,
        'title' => 'Rock Night',
        'description' => 'Loud music all night.',
        'venue_name' => 'Gelora Arena',
        'city' => 'Surabaya',
        'address' => 'Jl. Contoh No. 1',
        'starts_at' => now()->addDays(30)->toDateTimeString(),
        'sales_start_at' => now()->subDay()->toDateTimeString(),
        'sales_end_at' => now()->addDays(20)->toDateTimeString(),
        'ticket_types' => [
            ['name' => 'Regular', 'price' => 100, 'quota' => 50, 'max_per_order' => 4],
        ],
    ], $overrides);
}

/*
|--------------------------------------------------------------------------
| Organizer: create / update / list
|--------------------------------------------------------------------------
*/

it('creates a draft event with its ticket types in the resource format', function () {
    $category = Category::factory()->create();
    $organizer = User::factory()->organizer()->create();

    $response = actingAsApi($organizer)->postJson('/api/organizer/events', eventCrudPayload($category))
        ->assertCreated()
        ->assertJsonStructure(['message', 'data' => EVENT_CRUD_STRUCTURE])
        ->assertJsonPath('message', 'Event created successfully')
        ->assertJsonPath('data.title', 'Rock Night')
        ->assertJsonPath('data.city', 'Surabaya')
        ->assertJsonPath('data.status', 'draft');

    expect($response->json('data.starts_at'))->toMatch('/^\d{4}-\d{2}-\d{2}T/');

    $event = Event::where('slug', $response->json('data.slug'))->firstOrFail();

    expect($event->created_by)->toBe($organizer->id)
        ->and($event->category_id)->toBe($category->id)
        ->and($event->ticketTypes)->toHaveCount(1)
        ->and($event->ticketTypes->first()->name)->toBe('Regular');
});

it('creates an event without ticket types', function () {
    $category = Category::factory()->create();
    $payload = eventCrudPayload($category);
    unset($payload['ticket_types']);

    actingAsApi(User::factory()->organizer()->create())
        ->postJson('/api/organizer/events', $payload)
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft');
});

it('rejects invalid event input', function (array $overrides, string $field) {
    $category = Category::factory()->create();

    actingAsApi(User::factory()->organizer()->create())
        ->postJson('/api/organizer/events', eventCrudPayload($category, $overrides))
        ->assertStatus(422)
        ->assertJsonStructure(['error', 'message' => [$field]]);

    $this->assertDatabaseCount('events', 0);
})->with([
    'missing title' => [['title' => ''], 'title'],
    'unknown category' => [['category_id' => 999999], 'category_id'],
    'start date in the past' => [['starts_at' => '2000-01-01 10:00:00'], 'starts_at'],
    'sales end before sales start' => [[
        'starts_at' => '2099-06-01 10:00:00',
        'sales_start_at' => '2099-05-01 10:00:00',
        'sales_end_at' => '2099-04-01 10:00:00',
    ], 'sales_end_at'],
    'sales end after the event starts' => [[
        'starts_at' => '2099-06-01 10:00:00',
        'sales_start_at' => '2099-05-01 10:00:00',
        'sales_end_at' => '2099-07-01 10:00:00',
    ], 'sales_end_at'],
    'ticket type without quota' => [['ticket_types' => [['name' => 'X', 'price' => 10]]], 'ticket_types.0.quota'],
]);

it('forbids customers from creating events and requires authentication', function () {
    $category = Category::factory()->create();

    // Unauthenticated request first: actingAsApi() keeps its Authorization header for the rest of the test.
    $this->postJson('/api/organizer/events', eventCrudPayload($category))->assertUnauthorized();

    actingAsApi(User::factory()->create())
        ->postJson('/api/organizer/events', eventCrudPayload($category))
        ->assertForbidden();
});

it('updates an own draft event', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->ownedBy($organizer)->create();

    actingAsApi($organizer)->patchJson("/api/organizer/events/{$event->id}", [
        'title' => 'Updated Title',
        'city' => 'Jakarta',
    ])
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => EVENT_CRUD_STRUCTURE])
        ->assertJsonPath('data.title', 'Updated Title')
        ->assertJsonPath('data.city', 'Jakarta');

    $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Updated Title', 'city' => 'Jakarta']);
});

it('validates an event update', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->ownedBy($organizer)->create();

    actingAsApi($organizer)->patchJson("/api/organizer/events/{$event->id}", ['category_id' => 999999])
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['category_id']]);
});

it('lists the own events of an organizer with pagination meta', function () {
    $organizer = User::factory()->organizer()->create();
    Event::factory()->draft()->ownedBy($organizer)->count(2)->create();
    Event::factory()->ownedBy($organizer)->create();
    Event::factory()->count(2)->create();   // other organizers

    actingAsApi($organizer)->getJson('/api/organizer/events')
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['*' => EVENT_CRUD_STRUCTURE], 'meta' => EVENT_CRUD_META])
        ->assertJsonPath('meta.total', 3);

    actingAsApi($organizer)->getJson('/api/organizer/events?status=draft')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

/*
|--------------------------------------------------------------------------
| Public catalog
|--------------------------------------------------------------------------
*/

it('shows a published event in the resource format', function () {
    $event = Event::factory()->create();

    $this->getJson("/api/events/{$event->slug}")
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => EVENT_CRUD_STRUCTURE])
        ->assertJsonPath('data.id', $event->id)
        ->assertJsonPath('data.slug', $event->slug)
        ->assertJsonPath('data.status', 'published');
});

it('lists published events with pagination meta', function () {
    Event::factory()->count(3)->create();

    $this->getJson('/api/events')
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['*' => EVENT_CRUD_STRUCTURE], 'meta' => EVENT_CRUD_META])
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.current_page', 1);
});

it('filters public events by city, category and search term', function () {
    $music = Category::factory()->create();
    Event::factory()->create(['city' => 'Bandung', 'title' => 'Unique Festival Night', 'category_id' => $music->id]);
    Event::factory()->create(['city' => 'Jakarta']);

    $this->getJson('/api/events?city=Bandung')->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson('/api/events?search='.urlencode('Unique Festival'))->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson("/api/events?category_id={$music->id}")->assertOk()->assertJsonPath('meta.total', 1);
});

it('paginates public events', function () {
    Event::factory()->count(5)->create();

    $this->getJson('/api/events?per_page=2&page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.total', 5)
        ->assertJsonPath('meta.last_page', 3);
});

/*
|--------------------------------------------------------------------------
| Status workflow
|--------------------------------------------------------------------------
*/

it('walks an event through submit, approve, maintenance and resume', function () {
    $organizer = User::factory()->organizer()->create();
    $admin = User::factory()->admin()->create();
    $event = Event::factory()->draft()->ownedBy($organizer)->create();
    TicketType::factory()->for($event)->create();

    actingAsApi($organizer)->postJson("/api/organizer/events/{$event->id}/submit")
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => EVENT_CRUD_STRUCTURE])
        ->assertJsonPath('data.status', 'pending_review');

    actingAsApi($admin)->postJson("/api/admin/events/{$event->id}/approve")
        ->assertOk()
        ->assertJsonPath('data.status', 'published');

    actingAsApi($organizer)->postJson("/api/organizer/events/{$event->id}/maintenance")
        ->assertOk()
        ->assertJsonPath('data.status', 'maintenance');

    actingAsApi($organizer)->postJson("/api/organizer/events/{$event->id}/resume")
        ->assertOk()
        ->assertJsonPath('data.status', 'published');
});

it('lets an admin reject a pending event with a reason', function () {
    $event = Event::factory()->pendingReview()->create();

    actingAsApi(User::factory()->admin()->create())
        ->postJson("/api/admin/events/{$event->id}/reject", ['reason' => 'Venue not confirmed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected');

    expect($event->fresh()->status->value)->toBe('rejected');
});

it('lists every event for an admin and the review queue separately', function () {
    $admin = User::factory()->admin()->create();
    Event::factory()->draft()->create();
    Event::factory()->pendingReview()->count(2)->create();
    Event::factory()->create();

    actingAsApi($admin)->getJson('/api/admin/events')
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['*' => EVENT_CRUD_STRUCTURE], 'meta' => EVENT_CRUD_META])
        ->assertJsonPath('meta.total', 4);

    actingAsApi($admin)->getJson('/api/admin/events/pending-review')
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['*' => EVENT_CRUD_STRUCTURE], 'meta' => EVENT_CRUD_META])
        ->assertJsonPath('meta.total', 2);
});

it('soft deletes and restores an event as an admin', function () {
    $admin = User::factory()->admin()->create();
    $event = Event::factory()->draft()->create();

    actingAsApi($admin)->deleteJson("/api/admin/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Event deleted successfully');

    $this->assertSoftDeleted('events', ['id' => $event->id]);

    actingAsApi($admin)->postJson("/api/admin/events/{$event->id}/restore")
        ->assertOk()
        ->assertJsonPath('message', 'Event restored successfully');

    $this->assertNotSoftDeleted('events', ['id' => $event->id]);
});

it('returns 404 for an event that does not exist', function () {
    $organizer = User::factory()->organizer()->create();

    $this->getJson('/api/events/does-not-exist')->assertNotFound();
    actingAsApi($organizer)->patchJson('/api/organizer/events/999999', ['title' => 'X'])->assertNotFound();
});
