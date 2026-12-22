<?php

namespace Database\Factories;

use App\Enums\StatusEventEnum;
use App\Models\Category;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    public function definition(): array
    {
        $title = fake()->unique()->sentence(3);

        return [
            'category_id' => Category::factory(),
            'created_by' => User::factory()->organizer(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'description' => fake()->paragraph(),
            'venue_name' => fake()->company(),
            'city' => fake()->city(),
            'address' => fake()->streetAddress(),
            'starts_at' => now()->addDays(30),
            'sales_start_at' => now()->subDay(),
            'sales_end_at' => now()->addDays(25),
            'status' => StatusEventEnum::PUBLISHED,
        ];
    }

    public function ownedBy(User $organizer): static
    {
        return $this->state(fn () => ['created_by' => $organizer->id]);
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => StatusEventEnum::DRAFT]);
    }

    public function pendingReview(): static
    {
        return $this->state(fn () => ['status' => StatusEventEnum::PENDING_REVIEW]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['status' => StatusEventEnum::REJECTED]);
    }

    public function maintenance(): static
    {
        return $this->state(fn () => ['status' => StatusEventEnum::MAINTENANCE]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => ['status' => StatusEventEnum::CANCELLED]);
    }

    public function salesClosed(): static
    {
        return $this->state(fn () => [
            'sales_start_at' => now()->subDays(10),
            'sales_end_at' => now()->subDay(),
        ]);
    }
}
