<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->unique()->slug(2)];
    }

    // public function definition(): array
    // {
    //     return [
    //         'name' => RoleEnum::CUSTOMER->value,
    //     ];
    // }

    // public function organizer(): static
    // {
    //     return $this->state(fn() => ['name' => RoleEnum::ORGANIZER->value]);
    // }

    // public function admin(): static
    // {
    //     return $this->state(fn() => ['name' => RoleEnum::ADMIN->value]);
    // }

    // public function customer(): static
    // {
    //     return $this->state(fn() => ['name' => RoleEnum::CUSTOMER->value]);
    // }
}
