<?php

use App\Enums\RoleEnum;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

if (! function_exists('seedRoles')) {
    function seedRoles(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(['name' => $role->value]);
        }
    }
}

function userApiPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Jane Doe',
        'email' => 'jane.doe@example.com',
        'phone' => '081200000001',
        'password' => 'Password#123',
        'password_confirmation' => 'Password#123',
    ], $overrides);
}

const USER_API_STRUCTURE = ['id', 'name', 'email', 'roles', 'created_at'];
const USER_API_META = ['current_page', 'per_page', 'total', 'last_page'];

/*
|--------------------------------------------------------------------------
| Create admin / organizer
|--------------------------------------------------------------------------
*/

it('lets an admin create another admin', function () {
    seedRoles();
    $admin = User::factory()->admin()->create();

    actingAsApi($admin)->postJson('/api/admin/users/admins', userApiPayload())
        ->assertCreated()
        ->assertJsonStructure(['message', 'data' => USER_API_STRUCTURE])
        ->assertJsonPath('message', 'Admin created successfully')
        ->assertJsonPath('data.email', 'jane.doe@example.com')
        ->assertJsonPath('data.roles', 'admin')
        ->assertJsonMissingPath('data.password');

    $created = User::where('email', 'jane.doe@example.com')->first();

    expect($created->role->name->value)->toBe('admin')
        ->and(Hash::check('Password#123', $created->password))->toBeTrue();
});

it('lets an admin create an organizer', function () {
    seedRoles();
    $admin = User::factory()->admin()->create();

    actingAsApi($admin)->postJson('/api/admin/users/organizers', userApiPayload(['email' => 'org@example.com']))
        ->assertCreated()
        ->assertJsonStructure(['message', 'data' => USER_API_STRUCTURE])
        ->assertJsonPath('message', 'Organizer created successfully')
        ->assertJsonPath('data.roles', 'organizer');

    $this->assertDatabaseHas('users', ['email' => 'org@example.com']);
});

it('validates the payload when creating a user', function () {
    seedRoles();
    $admin = User::factory()->admin()->create();

    actingAsApi($admin)->postJson('/api/admin/users/admins', [])
        ->assertStatus(422)
        ->assertJsonStructure(['error', 'message' => ['name', 'email', 'phone', 'password']]);

    $existing = User::factory()->create();

    actingAsApi($admin)->postJson('/api/admin/users/admins', userApiPayload(['email' => $existing->email]))
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['email']]);

    actingAsApi($admin)->postJson('/api/admin/users/organizers', userApiPayload([
        'password' => 'weak',
        'password_confirmation' => 'weak',
    ]))->assertStatus(422)->assertJsonStructure(['message' => ['password']]);
});

it('forbids non admins from creating admins and organizers', function () {
    seedRoles();

    foreach ([User::factory()->organizer()->create(), User::factory()->create()] as $user) {
        actingAsApi($user)->postJson('/api/admin/users/admins', userApiPayload())->assertForbidden();
        actingAsApi($user)->postJson('/api/admin/users/organizers', userApiPayload())->assertForbidden();
    }

    $this->assertDatabaseMissing('users', ['email' => 'jane.doe@example.com']);
});

it('requires authentication for the admin user endpoints', function () {
    $this->getJson('/api/admin/users/admins')->assertUnauthorized();
    $this->getJson('/api/admin/users/organizers')->assertUnauthorized();
    $this->postJson('/api/admin/users/admins', userApiPayload())->assertUnauthorized();
});

/*
|--------------------------------------------------------------------------
| Lists
|--------------------------------------------------------------------------
*/

it('lists admins with pagination meta and only admins', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->admin()->count(2)->create();
    User::factory()->organizer()->count(2)->create();
    User::factory()->count(2)->create();

    $response = actingAsApi($admin)->getJson('/api/admin/users/admins')
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'data' => ['*' => USER_API_STRUCTURE],
            'meta' => USER_API_META,
        ])
        ->assertJsonPath('meta.total', 3);

    expect(collect($response->json('data'))->pluck('roles')->unique()->all())->toBe(['admin']);
});

it('lists organizers and only organizers', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->organizer()->count(3)->create();
    User::factory()->count(2)->create();

    $response = actingAsApi($admin)->getJson('/api/admin/users/organizers')
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'data' => ['*' => USER_API_STRUCTURE],
            'meta' => USER_API_META,
        ])
        ->assertJsonPath('meta.total', 3);

    expect(collect($response->json('data'))->pluck('roles')->unique()->all())->toBe(['organizer']);
});

it('searches admins by name', function () {
    $admin = User::factory()->admin()->create(['name' => 'Root Admin']);
    User::factory()->admin()->create(['name' => 'Zed Searchable']);
    User::factory()->admin()->create(['name' => 'Someone Else']);

    $response = actingAsApi($admin)->getJson('/api/admin/users/admins?search=Searchable')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    expect($response->json('data.0.name'))->toBe('Zed Searchable');
});

it('caps the page size of the user lists', function () {
    $admin = User::factory()->admin()->create();

    actingAsApi($admin)->getJson('/api/admin/users/admins?per_page=1000')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 50);

    actingAsApi($admin)->getJson('/api/admin/users/admins?per_page=0')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 1);
});

it('forbids non admins from listing users', function () {
    foreach ([User::factory()->organizer()->create(), User::factory()->create()] as $user) {
        actingAsApi($user)->getJson('/api/admin/users/admins')->assertForbidden();
        actingAsApi($user)->getJson('/api/admin/users/organizers')->assertForbidden();
    }
});

/*
|--------------------------------------------------------------------------
| Update admin
|--------------------------------------------------------------------------
*/

it('lets an admin update another admin', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->admin()->create();

    actingAsApi($admin)->patchJson("/api/admin/users/admins/{$target->id}", ['name' => 'Renamed Admin'])
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => USER_API_STRUCTURE])
        ->assertJsonPath('message', 'Admin Updated successfully')
        ->assertJsonPath('data.name', 'Renamed Admin')
        ->assertJsonPath('data.roles', 'admin');

    $this->assertDatabaseHas('users', ['id' => $target->id, 'name' => 'Renamed Admin']);
});

it('hashes the password when an admin updates it', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->admin()->create();

    actingAsApi($admin)->patchJson("/api/admin/users/admins/{$target->id}", [
        'password' => 'Changed#456',
        'password_confirmation' => 'Changed#456',
    ])->assertOk();

    $fresh = $target->fresh();

    expect($fresh->password)->not->toBe('Changed#456')
        ->and(Hash::check('Changed#456', $fresh->password))->toBeTrue();
});

it('refuses to update a user who is not an admin through the admin endpoint', function () {
    $admin = User::factory()->admin()->create();
    $organizer = User::factory()->organizer()->create();

    actingAsApi($admin)->patchJson("/api/admin/users/admins/{$organizer->id}", ['name' => 'Hacked'])
        ->assertForbidden();

    $this->assertDatabaseMissing('users', ['id' => $organizer->id, 'name' => 'Hacked']);
});

it('validates the admin update payload', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->admin()->create();
    $other = User::factory()->create();

    actingAsApi($admin)->patchJson("/api/admin/users/admins/{$target->id}", ['email' => $other->email])
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['email']]);
});

it('forbids non admins from updating an admin', function () {
    $target = User::factory()->admin()->create();

    foreach ([User::factory()->organizer()->create(), User::factory()->create()] as $user) {
        actingAsApi($user)->patchJson("/api/admin/users/admins/{$target->id}", ['name' => 'Nope'])
            ->assertForbidden();
    }
});

/*
|--------------------------------------------------------------------------
| Delete / restore / find deleted
|--------------------------------------------------------------------------
*/

it('lets an admin delete another admin', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->admin()->create();

    actingAsApi($admin)->deleteJson("/api/admin/users/{$target->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Admin deleted successfully');

    $this->assertSoftDeleted('users', ['id' => $target->id]);
});

it('does not let an admin delete themselves', function () {
    $admin = User::factory()->admin()->create();

    actingAsApi($admin)->deleteJson("/api/admin/users/{$admin->id}")->assertForbidden();

    $this->assertNotSoftDeleted('users', ['id' => $admin->id]);
});

it('refuses to delete a user who is not an admin', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();

    actingAsApi($admin)->deleteJson("/api/admin/users/{$customer->id}")->assertForbidden();

    $this->assertNotSoftDeleted('users', ['id' => $customer->id]);
});

it('forbids non admins from deleting users', function () {
    $target = User::factory()->admin()->create();

    foreach ([User::factory()->organizer()->create(), User::factory()->create()] as $user) {
        actingAsApi($user)->deleteJson("/api/admin/users/{$target->id}")->assertForbidden();
    }

    $this->assertNotSoftDeleted('users', ['id' => $target->id]);
});

it('lets an admin restore a deleted user', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();
    $target->delete();

    actingAsApi($admin)->postJson("/api/admin/users/{$target->id}/restore")
        ->assertOk()
        ->assertJsonPath('message', 'User restored successfully');

    $this->assertNotSoftDeleted('users', ['id' => $target->id]);
});

it('forbids non admins from restoring users', function () {
    $target = User::factory()->create();
    $target->delete();

    actingAsApi(User::factory()->organizer()->create())
        ->postJson("/api/admin/users/{$target->id}/restore")
        ->assertForbidden();

    $this->assertSoftDeleted('users', ['id' => $target->id]);
});

it('finds a deleted user by e-mail', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();
    $target->delete();

    actingAsApi($admin)->getJson('/api/admin/users/deleted?email='.urlencode($target->email))
        ->assertOk()
        ->assertJsonStructure(['message', 'data' => USER_API_STRUCTURE])
        ->assertJsonPath('data.id', $target->id)
        ->assertJsonPath('data.email', $target->email);
});

it('returns 404 for an unknown deleted user and 422 without an e-mail', function () {
    $admin = User::factory()->admin()->create();
    $active = User::factory()->create();

    actingAsApi($admin)->getJson('/api/admin/users/deleted?email='.urlencode('ghost@example.com'))->assertNotFound();
    actingAsApi($admin)->getJson('/api/admin/users/deleted?email='.urlencode($active->email))->assertNotFound();
    actingAsApi($admin)->getJson('/api/admin/users/deleted')
        ->assertStatus(422)
        ->assertJsonStructure(['message' => ['email']]);
});

it('forbids non admins from searching deleted users', function () {
    actingAsApi(User::factory()->organizer()->create())
        ->getJson('/api/admin/users/deleted?email='.urlencode('someone@example.com'))
        ->assertForbidden();
});
