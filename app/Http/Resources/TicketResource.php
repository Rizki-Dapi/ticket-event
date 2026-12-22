<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order' => new OrderResource($this->whenLoaded('order')),
            'order_item' => new OrderItemResource($this->whenLoaded('orderItem')),
            'user' => $this->whenLoaded('user', fn () => [
                'name' => $this->user->name,
            ]),
            'event' => new EventResource($this->whenLoaded('event')),
            'ticket_type' => $this->whenLoaded('ticketType', fn () => [
                'name' => $this->ticketType->name,
                'price' => $this->ticketType->price,
            ]),
            'ticket_code' => $this->ticket_code,
            'status' => $this->status,
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
        ];
    }
}
