<?php

namespace Database\Factories;

use App\Enums\StatusOrderEnum;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_code' => 'ORD-'.Str::upper(Str::random(12)),
            'user_id' => User::factory(),
            'event_id' => Event::factory(),
            'status' => StatusOrderEnum::PENDING,
            'total_amount' => 0,
            'expires_at' => now()->addMinutes(15),
            'idempotency_key' => (string) Str::uuid(),
        ];
    }

    public function status(StatusOrderEnum $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => StatusOrderEnum::EXPIRED,
            'expires_at' => now()->subMinute(),
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn () => ['status' => StatusOrderEnum::PAID, 'paid_at' => now()]);
    }

    public function overdue(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }
}
