<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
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
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'venue_name' => $this->venue_name,
            'city' => $this->city,
            'address' => $this->address,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'sales_start_at' => $this->sales_start_at?->toIso8601String(),
            'sales_end_at' => $this->sales_end_at?->toIso8601String(),
            'status' => $this->status,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'created_by' => $this->whenLoaded('creator', fn () => [
                'name' => $this->creator->name,
            ]),
            'ticket_types' => TicketTypeResource::collection($this->whenLoaded('ticketTypes')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
