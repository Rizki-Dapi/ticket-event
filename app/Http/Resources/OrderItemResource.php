<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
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
            'order' => $this->whenLoaded('order', fn () => [
                'id' => $this->order->id,
                'order_code' => $this->order->order_code,
                'total_amount' => $this->order->total_amount,
                'expires_at' => $this->order->expires_at?->toIso8601String(),
                'paid_at' => $this->order->paid_at?->toIso8601String(),
                'cancel_reason' => $this->order->cancel_reason,
                'user' => $this->when(
                    $this->order->relationLoaded('user'),
                    fn () => ['name' => $this->order->user->name],
                ),
            ]),
            'ticket_type' => $this->whenLoaded('ticketType', fn () => [
                'id' => $this->ticketType->id,
                'name' => $this->ticketType->name,
                'price' => $this->ticketType->price,
            ]),
            'quantity' => $this->quantity,
            'unit_price' => $this->unit_price,
            'subtotal' => $this->subtotal,
        ];
    }
}
