<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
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
            'order_code' => $this->order_code,
            'status' => $this->status,
            'total_amount' => $this->total_amount,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'idempotency_key' => $this->idempotency_key,
            'user' => $this->whenLoaded('user', fn () => [
                'name' => $this->user->name,
            ]),
            'event' => $this->whenLoaded('event', fn () => [
                'title' => $this->event->title,
                'slug' => $this->event->slug,
            ]),
            'items' => $this->whenLoaded('items', fn () => OrderItemResource::collection($this->items)),
        ];
    }
}
