<?php

namespace Database\Factories;

use App\Enums\StatusPaymentEnum;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'provider' => 'stripe',
            'provider_ref' => 'cs_test_'.Str::random(24),
            'provider_payment_id' => null,
            'amount' => 100,
            'currency' => 'usd',
            'status' => StatusPaymentEnum::PENDING,
            'payment_url' => 'https://checkout.stripe.com/c/pay/test',
            'expires_at' => now()->addMinutes(30),
        ];
    }

    public function status(StatusPaymentEnum $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function paid(string $paymentIntent = 'pi_test_123'): static
    {
        return $this->state(fn () => [
            'status' => StatusPaymentEnum::SUCCESS,
            'provider_payment_id' => $paymentIntent,
            'paid_at' => now(),
        ]);
    }
}
