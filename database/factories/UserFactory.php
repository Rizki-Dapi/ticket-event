<?php

namespace Database\Factories;

use App\Enums\RoleEnum;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->unique()->numerify('08##########'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role_id' => fn () => static::roleId(RoleEnum::CUSTOMER),
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role_id' => static::roleId(RoleEnum::ADMIN)]);
    }

    public function organizer(): static
    {
        return $this->state(fn () => ['role_id' => static::roleId(RoleEnum::ORGANIZER)]);
    }

    public function customer(): static
    {
        return $this->state(fn () => ['role_id' => static::roleId(RoleEnum::CUSTOMER)]);
    }

    protected static function roleId(RoleEnum $role): int
    {
        return Role::firstOrCreate(['name' => $role->value])->id;
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
