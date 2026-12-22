<?php

use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Payment\StripeWebhookProcessorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function bearer(User $user): array
{
    return [
        'Authorization' => 'Bearer '.JWTAuth::fromUser($user),
        'Accept' => 'application/json',
    ];
}

function actingAsApi(User $user)
{
    return test()->withHeaders(bearer($user));
}

function publishedEventWithTickets(int $quota = 10, int|float $price = 100): array
{
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->ownedBy($organizer)->create();
    $ticketType = TicketType::factory()->for($event)->quota($quota)->priced($price)->create();

    return [$organizer, $event, $ticketType];
}

function placeOrder(User $customer, TicketType $ticketType, int $quantity = 1, ?string $key = null): Order
{
    return app(OrderService::class)->createOrder($customer, [
        'event_id' => $ticketType->event_id,
        'idempotency_key' => $key ?? (string) Str::uuid(),
        'items' => [['ticket_type_id' => $ticketType->id, 'quantity' => $quantity]],
    ]);
}

function paymentFor(Order $order): Payment
{
    return Payment::factory()->create([
        'order_id' => $order->id,
        'amount' => $order->total_amount,
    ]);
}

function expireOverdueOrders(): void
{
    test()->travel(31)->minutes();
    Artisan::call('orders:expire');
}

function stripeEvent(string $id, string $type, array $object): array
{
    return ['id' => $id, 'type' => $type, 'data' => ['object' => $object]];
}

function paidSessionEvent(Payment $payment, string $eventId = 'evt_paid_1', string $paymentIntent = 'pi_test_1'): array
{
    return stripeEvent($eventId, 'checkout.session.completed', [
        'id' => $payment->provider_ref,
        'payment_status' => 'paid',
        'payment_intent' => $paymentIntent,
    ]);
}

function processStripeEvent(array $event): void
{
    app(StripeWebhookProcessorService::class)->handle($event);
}

function paidOrder(User $customer, TicketType $ticketType, int $quantity = 2): array
{
    $order = placeOrder($customer, $ticketType, $quantity);
    $payment = paymentFor($order);

    processStripeEvent(paidSessionEvent($payment, 'evt_paid_'.$order->id, 'pi_'.$order->id));

    return [$order->refresh(), $payment->refresh()];
}
