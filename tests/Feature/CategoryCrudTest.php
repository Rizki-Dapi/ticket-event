<?php

use App\Models\Category;
use App\Models\User;
use Illuminate\Http\UploadedFile;

const CATEGORY_CRUD_STRUCTURE = ['id', 'name', 'slug', 'created_at'];

it('creates a category and returns it in the resource format', function () {
    $admin = User::factory()->admin()->create();

    $response = actingAsApi($admin)->postJson('/api/admin/categories', ['name' => 'Music'])
        ->assertCreated()
        ->assertJsonStructure(['message', 'data' => CATEGORY_CRUD_STRUCTURE])
        ->assertJsonPath('message', 'Category created successfully')
        ->assertJsonPath('data.name', 'Music');

    expect($response->json('data.slug'))->toBeString()->not->toBeEmpty()
        ->and($response->json('data.created_at'))->toMatch('/^\d{4}-\d{2}-\d{2}T/');

    $this->assertDatabaseHas('categories', ['name' => 'Music']);
});

it('validates the category payload', function () {
    $admin = User::factory()->admin()->create();

    actingAsApi($admin)->postJson('/api/admin/categories', [])
        ->assertStatus(422)
        ->assertJsonStructure(['error', 'message' => ['name']]);

    actingAsApi($admin)->postJson('/api/admin/categories', ['name' => str_repeat('a', 101)])
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['name']]);
});

it('rejects an icon that is not an image', function () {
    $admin = User::factory()->admin()->create();

    actingAsApi($admin)->post('/api/admin/categories', [
        'name' => 'Bad Icon',
        'icon' => UploadedFile::fake()->create('document.pdf', 10, 'application/pdf'),
    ])->assertStatus(422)->assertJsonStructure(['message' => ['icon']]);

    $this->assertDatabaseMissing('categories', ['name' => 'Bad Icon']);
});

it('lists categories in the resource format', function () {
    Category::factory()->count(3)->create();

    $this->getJson('/api/categories')
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => ['*' => CATEGORY_CRUD_STRUCTURE]])
        ->assertJsonCount(3, 'data');
});

it('shows a category by slug in the resource format', function () {
    $category = Category::factory()->create();

    $this->getJson("/api/categories/{$category->slug}")
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => CATEGORY_CRUD_STRUCTURE])
        ->assertJsonPath('data.id', $category->id)
        ->assertJsonPath('data.slug', $category->slug);
});

it('updates a category name', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create(['name' => 'Old Name']);

    actingAsApi($admin)->patchJson("/api/admin/categories/{$category->id}", ['name' => 'New Name'])
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => CATEGORY_CRUD_STRUCTURE])
        ->assertJsonPath('data.name', 'New Name');

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'New Name']);
});

it('allows an update that keeps the same name but rejects another category name', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create(['name' => 'Alpha']);
    Category::factory()->create(['name' => 'Beta']);

    actingAsApi($admin)->patchJson("/api/admin/categories/{$category->id}", ['name' => 'Alpha'])->assertOk();

    actingAsApi($admin)->patchJson("/api/admin/categories/{$category->id}", ['name' => 'Beta'])
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['name']]);
});

it('deletes an unused category', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();

    actingAsApi($admin)->deleteJson("/api/admin/categories/{$category->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Category deleted successfully');

    $this->assertDatabaseMissing('categories', ['id' => $category->id]);
});

it('returns 404 when updating or deleting a category that does not exist', function () {
    $admin = User::factory()->admin()->create();

    actingAsApi($admin)->patchJson('/api/admin/categories/999999', ['name' => 'X'])->assertNotFound();
    actingAsApi($admin)->deleteJson('/api/admin/categories/999999')->assertNotFound();
});

it('forbids non admins from updating or deleting a category', function () {
    $category = Category::factory()->create(['name' => 'Protected']);

    foreach ([User::factory()->organizer()->create(), User::factory()->create()] as $user) {
        actingAsApi($user)->patchJson("/api/admin/categories/{$category->id}", ['name' => 'Hacked'])->assertForbidden();
        actingAsApi($user)->deleteJson("/api/admin/categories/{$category->id}")->assertForbidden();
    }

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Protected']);
});
