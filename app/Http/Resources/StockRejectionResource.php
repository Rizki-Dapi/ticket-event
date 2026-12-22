<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockRejectionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ticket_type_id' => (int) $this->ticket_type_id,
            'ticket_type_name' => $this->ticket_type_name,
            'rejections' => (int) $this->rejections,
            'users' => (int) $this->users,
            'requested_quantity' => (int) $this->requested_quantity,
        ];
    }
}
