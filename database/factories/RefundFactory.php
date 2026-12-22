<?php

namespace Database\Factories;

use App\Enums\StatusPaymentEnum;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Refund>
 */
class RefundFactory extends Factory
{
    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory(),
            'provider' => 'stripe',
            'provider_refund_id' => null,
            'idempotency_key' => 'refund-'.Str::uuid(),
            'amount' => 100,
            'status' => StatusPaymentEnum::PENDING,
            'reason' => 'requested_by_customer',
        ];
    }

    public function submitted(string $providerRefundId = 're_test_123'): static
    {
        return $this->state(fn () => ['provider_refund_id' => $providerRefundId]);
    }
}
