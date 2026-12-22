<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'ticket_type_id' => TicketType::factory(),
            'quantity' => 1,
            'unit_price' => 100,
            'subtotal' => 100,
        ];
    }

    public function forTicketType(TicketType $ticketType, int $quantity = 1): static
    {
        return $this->state(fn () => [
            'ticket_type_id' => $ticketType->id,
            'quantity' => $quantity,
            'unit_price' => $ticketType->price,
            'subtotal' => $ticketType->price * $quantity,
        ]);
    }
}
