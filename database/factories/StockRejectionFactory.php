<?php

namespace Database\Factories;

use App\Models\StockRejection;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockRejection>
 */
class StockRejectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ticket_type_id' => TicketType::factory(),
            'user_id' => User::factory(),
            'requested_quantity' => 1,
            'available_at_request' => 0,
        ];
    }
}
