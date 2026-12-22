<?php

namespace Database\Factories;

use App\Enums\StatusOrderEnum;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'order_item_id' => OrderItem::factory(),
            'user_id' => User::factory(),
            'event_id' => Event::factory(),
            'ticket_type_id' => TicketType::factory(),
            'ticket_code' => 'TCK-'.Str::upper(Str::random(16)),
            'status' => StatusOrderEnum::ISSUED,
        ];
    }

    public function checkedIn(): static
    {
        return $this->state(fn () => [
            'status' => StatusOrderEnum::CHECKED_IN,
            'checked_in_at' => now(),
        ]);
    }

    public function status(StatusOrderEnum $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
