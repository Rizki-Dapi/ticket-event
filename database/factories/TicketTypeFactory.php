<?php

namespace Database\Factories;

use App\Enums\StatusTicketTypeEnum;
use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketType>
 */
class TicketTypeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'name' => fake()->randomElement(['Regular', 'VIP', 'Festival']).' '.fake()->unique()->numberBetween(1, 99999),
            'price' => 100,
            'quota' => 10,
            'reserved' => 0,
            'sold' => 0,
            'max_per_order' => 4,
            'status' => StatusTicketTypeEnum::ACTIVE,
        ];
    }

    public function quota(int $quota): static
    {
        return $this->state(fn () => ['quota' => $quota]);
    }

    public function priced(float|int $price): static
    {
        return $this->state(fn () => ['price' => $price]);
    }

    public function withStock(int $reserved = 0, int $sold = 0): static
    {
        return $this->state(fn () => ['reserved' => $reserved, 'sold' => $sold]);
    }

    public function maintenance(): static
    {
        return $this->state(fn () => ['status' => StatusTicketTypeEnum::MAINTENANCE]);
    }
}
