<?php

use App\Enums\StatusOrderEnum;
use App\Models\User;
use App\Services\Payment\StripePaymentService;

it('returns the Stripe checkout session for the owner of a pending order', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    $order = placeOrder($customer, $ticketType, 2);
    $payment = paymentFor($order);

    // Stripe tidak dipanggil di tes: service di-mock dan hanya memastikan controller meneruskan user + order.
    $this->mock(StripePaymentService::class)
        ->shouldReceive('createCheckout')
        ->once()
        ->withArgs(fn (User $user, $given) => $user->is($customer) && $given->is($order))
        ->andReturn($payment);

    actingAsApi($customer)->postJson("/api/orders/{$order->id}/checkout")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');
});

it('does not create a checkout for someone elses order', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $order = placeOrder(User::factory()->create(), $ticketType);

    // Service asli: otorisasi harus menolak SEBELUM Stripe disentuh.
    actingAsApi(User::factory()->create())->postJson("/api/orders/{$order->id}/checkout")->assertForbidden();

    $this->assertDatabaseCount('payments', 0);
});

it('requires authentication to checkout', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $order = placeOrder(User::factory()->create(), $ticketType);

    $this->postJson("/api/orders/{$order->id}/checkout")->assertUnauthorized();
});

it('does not create a checkout for an order that is no longer pending', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    $order = placeOrder($customer, $ticketType);
    $order->update(['status' => StatusOrderEnum::CANCELLED]);

    actingAsApi($customer)->postJson("/api/orders/{$order->id}/checkout")
        ->assertStatus(409);   // DomainException; Stripe tidak dipanggil

    $this->assertDatabaseCount('payments', 0);
});
