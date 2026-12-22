<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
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
            'payment' => new PaymentResource($this->whenLoaded('payment')),
            'provider' => $this->provider,
            'provider_refund_id' => $this->provider_refund_id,
            'idempotency_key' => $this->idempotency_key,
            'amount' => $this->amount,
            'status' => $this->status,
            'reason' => $this->reason,
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
