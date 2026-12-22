<?php

use App\Models\Category;
use App\Models\Event;
use App\Models\User;

it('lists categories for everyone', function () {
    Category::factory()->count(2)->create();

    $this->getJson('/api/categories')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('shows a category by slug and returns 404 for an unknown slug', function () {
    $category = Category::factory()->create();

    $this->getJson("/api/categories/{$category->slug}")->assertOk()->assertJsonPath('data.name', $category->name);
    $this->getJson('/api/categories/does-not-exist')->assertNotFound();
});

it('lets an admin create a category', function () {
    actingAsApi(User::factory()->admin()->create())
        ->postJson('/api/admin/categories', ['name' => 'Music'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Music');

    $this->assertDatabaseHas('categories', ['name' => 'Music']);
});

it('rejects a duplicate category name', function () {
    Category::factory()->create(['name' => 'Music']);

    actingAsApi(User::factory()->admin()->create())
        ->postJson('/api/admin/categories', ['name' => 'Music'])
        ->assertStatus(422);
});

it('forbids organizers and customers from managing categories', function () {
    foreach ([User::factory()->organizer()->create(), User::factory()->create()] as $user) {
        actingAsApi($user)->postJson('/api/admin/categories', ['name' => 'Sports'])->assertForbidden();
    }

    $this->assertDatabaseMissing('categories', ['name' => 'Sports']);
});

it('requires authentication to manage categories', function () {
    $this->postJson('/api/admin/categories', ['name' => 'Sports'])->assertUnauthorized();
});

it('refuses to delete a category that is used by an event', function () {
    $category = Category::factory()->create();
    Event::factory()->create(['category_id' => $category->id]);

    actingAsApi(User::factory()->admin()->create())
        ->deleteJson("/api/admin/categories/{$category->id}")
        ->assertStatus(409);

    $this->assertDatabaseHas('categories', ['id' => $category->id]);
});

it('deletes an unused category', function () {
    $category = Category::factory()->create();

    actingAsApi(User::factory()->admin()->create())
        ->deleteJson("/api/admin/categories/{$category->id}")
        ->assertOk();

    $this->assertDatabaseMissing('categories', ['id' => $category->id]);
});
