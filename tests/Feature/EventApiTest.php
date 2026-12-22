<?php

use App\Enums\StatusEventEnum;
use App\Models\Category;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;

function eventPayload(Category $category, array $overrides = []): array
{
    return array_merge([
        'category_id' => $category->id,
        'title' => 'Rock Night',
        'description' => 'Loud music.',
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

// ------------------------------------------------------------------ publik

it('lists only published events to the public', function () {
    $published = Event::factory()->create();
    Event::factory()->draft()->create();
    Event::factory()->pendingReview()->create();
    Event::factory()->rejected()->create();

    $response = $this->getJson('/api/events')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.slug'))->toBe($published->slug)
        ->and($response->json('meta.total'))->toBe(1);
});

it('shows a published event by slug but hides drafts', function () {
    $published = Event::factory()->create();
    $draft = Event::factory()->draft()->create();

    $this->getJson("/api/events/{$published->slug}")->assertOk()->assertJsonPath('data.title', $published->title);
    $this->getJson("/api/events/{$draft->slug}")->assertNotFound();
});

// ------------------------------------------------------------------ penyelenggara

it('lets an organizer create a draft event together with its ticket types', function () {
    $organizer = User::factory()->organizer()->create();
    $category = Category::factory()->create();

    actingAsApi($organizer)
        ->postJson('/api/organizer/events', eventPayload($category))
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft');

    $event = Event::where('title', 'Rock Night')->firstOrFail();
    expect($event->created_by)->toBe($organizer->id);
    $this->assertDatabaseHas('ticket_types', ['event_id' => $event->id, 'name' => 'Regular', 'quota' => 50]);
});

it('validates event input', function () {
    $organizer = User::factory()->organizer()->create();
    $category = Category::factory()->create();

    actingAsApi($organizer)->postJson('/api/organizer/events', eventPayload($category, [
        'starts_at' => now()->subDay()->toDateTimeString(),     // masa lalu
        'title' => '',
    ]))->assertStatus(422);
});

it('forbids customers from creating events', function () {
    actingAsApi(User::factory()->create())
        ->postJson('/api/organizer/events', eventPayload(Category::factory()->create()))
        ->assertForbidden();
});

it('lists only the events of the logged in organizer', function () {
    $organizer = User::factory()->organizer()->create();
    Event::factory()->ownedBy($organizer)->draft()->count(2)->create();
    Event::factory()->draft()->create();   // milik penyelenggara lain

    actingAsApi($organizer)->getJson('/api/organizer/events')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('does not let an organizer edit or submit someone elses event', function () {
    $owner = User::factory()->organizer()->create();
    $other = User::factory()->organizer()->create();
    $event = Event::factory()->ownedBy($owner)->draft()->create();

    actingAsApi($other)->patchJson("/api/organizer/events/{$event->id}", ['title' => 'Hijacked'])->assertForbidden();
    actingAsApi($other)->postJson("/api/organizer/events/{$event->id}/submit")->assertForbidden();

    expect($event->fresh()->title)->not->toBe('Hijacked');
});

// ------------------------------------------------------------------ alur persetujuan

it('moves an event from draft to pending review when submitted', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->ownedBy($organizer)->draft()->create();
    TicketType::factory()->for($event)->create();

    actingAsApi($organizer)->postJson("/api/organizer/events/{$event->id}/submit")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_review');
});

it('refuses to submit an event without a sellable ticket type', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->ownedBy($organizer)->draft()->create();

    actingAsApi($organizer)->postJson("/api/organizer/events/{$event->id}/submit")->assertStatus(422);

    expect($event->fresh()->status)->toBe(StatusEventEnum::DRAFT);
});

it('lets an admin approve a pending event', function () {
    $event = Event::factory()->pendingReview()->create();
    TicketType::factory()->for($event)->create();

    actingAsApi(User::factory()->admin()->create())
        ->postJson("/api/admin/events/{$event->id}/approve")
        ->assertOk()
        ->assertJsonPath('data.status', 'published');
});

it('lets an admin reject a pending event', function () {
    $event = Event::factory()->pendingReview()->create();

    actingAsApi(User::factory()->admin()->create())
        ->postJson("/api/admin/events/{$event->id}/reject", ['reason' => 'Venue not confirmed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected');
});

it('refuses an illegal status transition', function () {
    $draft = Event::factory()->draft()->create();   // draft tidak boleh langsung published
    TicketType::factory()->for($draft)->create();

    actingAsApi(User::factory()->admin()->create())
        ->postJson("/api/admin/events/{$draft->id}/approve")
        ->assertStatus(409);

    expect($draft->fresh()->status)->toBe(StatusEventEnum::DRAFT);
});

it('forbids organizers from approving their own event', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->ownedBy($organizer)->pendingReview()->create();
    TicketType::factory()->for($event)->create();

    actingAsApi($organizer)->postJson("/api/admin/events/{$event->id}/approve")->assertForbidden();

    expect($event->fresh()->status)->toBe(StatusEventEnum::PENDING_REVIEW);
});

it('lists events waiting for review for admins only', function () {
    Event::factory()->pendingReview()->count(2)->create();
    Event::factory()->draft()->create();

    actingAsApi(User::factory()->admin()->create())->getJson('/api/admin/events/pending-review')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    actingAsApi(User::factory()->organizer()->create())->getJson('/api/admin/events/pending-review')->assertForbidden();
});

it('soft deletes and restores an event as admin', function () {
    $event = Event::factory()->draft()->create();
    $admin = User::factory()->admin()->create();

    actingAsApi($admin)->deleteJson("/api/admin/events/{$event->id}")->assertOk();
    $this->assertSoftDeleted('events', ['id' => $event->id]);

    actingAsApi($admin)->postJson("/api/admin/events/{$event->id}/restore")->assertOk();
    $this->assertNotSoftDeleted('events', ['id' => $event->id]);
});
