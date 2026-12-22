<?php

use App\Enums\StatusOrderEnum;
use App\Enums\StatusPaymentEnum;
use App\Jobs\RefundPaymentJob;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/*
 | Permintaan refund lewat API; hasil akhirnya (succeeded / failed) datang lewat webhook Stripe,
 | yang di sini dipicu dengan memanggil processor langsung. RefundPaymentJob di-fake (Stripe tidak dipanggil).
 */
beforeEach(fn () => Queue::fake());

function refundBody(array $ticketIds, string $key = 'refund-1'): array
{
    return ['idempotency_key' => $key, 'ticket_ids' => $ticketIds];
}

function stripeRefundEvent(Refund $refund, string $status, string $eventId = 'evt_refund', string $providerRefundId = 're_test_1'): array
{
    return stripeEvent($eventId, 'refund.updated', [
        'id' => $providerRefundId,
        'status' => $status,
        'metadata' => ['refund_id' => (string) $refund->id, 'payment_id' => (string) $refund->payment_id],
    ]);
}

it('requests a refund for one ticket and locks that ticket against a second refund', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 10, price: 100);
    $customer = User::factory()->create();
    [$order, $payment] = paidOrder($customer, $ticketType, 2);
    $ticketIds = $order->tickets()->pluck('id')->all();

    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", refundBody([$ticketIds[0]]))
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'pending');

    $refund = Refund::firstOrFail();
    expect((float) $refund->amount)->toBe(100.0)
        ->and($order->tickets()->find($ticketIds[0])->status)->toBe(StatusOrderEnum::REFUNDPENDING)
        ->and($order->tickets()->find($ticketIds[1])->status)->toBe(StatusOrderEnum::ISSUED)
        ->and($payment->fresh()->status)->toBe(StatusPaymentEnum::REFUNDPENDING);
    Queue::assertPushed(RefundPaymentJob::class, 1);

    // Tiket yang sama dengan idempotency key lain tidak boleh di-refund dua kali.
    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", refundBody([$ticketIds[0]], 'refund-2'))
        ->assertStatus(422);
    expect(Refund::count())->toBe(1);
});

it('treats a repeated refund request with the same idempotency key as the same refund', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    [$order, $payment] = paidOrder($customer, $ticketType, 2);
    $ticketId = $order->tickets()->value('id');

    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", refundBody([$ticketId]))->assertStatus(202);
    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", refundBody([$ticketId]))->assertStatus(202);

    expect(Refund::count())->toBe(1);
    Queue::assertPushed(RefundPaymentJob::class, 1);
});

it('does not let another customer refund the payment', function () {
    [, , $ticketType] = publishedEventWithTickets();
    [$order, $payment] = paidOrder(User::factory()->create(), $ticketType, 1);

    actingAsApi(User::factory()->create())
        ->postJson("/api/payments/{$payment->id}/refunds", refundBody([$order->tickets()->value('id')]))
        ->assertForbidden();

    expect(Refund::count())->toBe(0)
        ->and($order->tickets()->value('status'))->toBe(StatusOrderEnum::ISSUED);
});

it('refuses to refund tickets from an unpaid order', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    $order = placeOrder($customer, $ticketType);
    $payment = paymentFor($order);

    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", refundBody([1]))->assertStatus(422);
});

it('validates the refund request', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    [, $payment] = paidOrder($customer, $ticketType, 1);

    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", ['ticket_ids' => []])->assertStatus(422);
});

// ------------------------------------------------------------------ hasil dari Stripe

it('completes a partial refund: ticket refunded, stock returned, order still paid', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 10, price: 100);
    $customer = User::factory()->create();
    [$order, $payment] = paidOrder($customer, $ticketType, 2);
    $ticketIds = $order->tickets()->pluck('id')->all();
    expect($ticketType->fresh()->sold)->toBe(2);

    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", refundBody([$ticketIds[0]]))->assertStatus(202);
    $refund = Refund::firstOrFail();

    processStripeEvent(stripeRefundEvent($refund, 'succeeded'));

    expect($refund->fresh()->status->value)->toBe('succeeded')
        ->and($refund->fresh()->provider_refund_id)->toBe('re_test_1')
        ->and($order->tickets()->find($ticketIds[0])->status)->toBe(StatusOrderEnum::REFUNDED)
        ->and($order->tickets()->find($ticketIds[1])->status)->toBe(StatusOrderEnum::ISSUED)
        ->and($ticketType->fresh()->sold)->toBe(1)
        ->and($order->fresh()->status)->toBe(StatusOrderEnum::PAID)
        ->and($payment->fresh()->status)->toBe(StatusPaymentEnum::SUCCESS);
});

it('completes a full refund: order refunded, payment refunded, all stock returned', function () {
    [, , $ticketType] = publishedEventWithTickets(quota: 10, price: 100);
    $customer = User::factory()->create();
    [$order, $payment] = paidOrder($customer, $ticketType, 2);

    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", refundBody($order->tickets()->pluck('id')->all()))
        ->assertStatus(202);
    processStripeEvent(stripeRefundEvent(Refund::firstOrFail(), 'succeeded'));

    expect($order->fresh()->status)->toBe(StatusOrderEnum::REFUNDED)
        ->and($payment->fresh()->status)->toBe(StatusPaymentEnum::REFUNDED)
        ->and($ticketType->fresh()->sold)->toBe(0);
    $this->assertDatabaseHas('order_status_histories', [
        'order_id' => $order->id, 'from_status' => 'paid', 'to_status' => 'refunded',
    ]);
});

it('gives the tickets back and allows a new request when Stripe reports a failed refund', function () {
    [, , $ticketType] = publishedEventWithTickets();
    $customer = User::factory()->create();
    [$order, $payment] = paidOrder($customer, $ticketType, 2);
    $ticketId = $order->tickets()->value('id');

    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", refundBody([$ticketId]))->assertStatus(202);
    $refund = Refund::firstOrFail();

    processStripeEvent(stripeRefundEvent($refund, 'failed'));

    expect($refund->fresh()->status->value)->toBe('failed')
        ->and($order->tickets()->find($ticketId)->status)->toBe(StatusOrderEnum::ISSUED);

    actingAsApi($customer)->postJson("/api/payments/{$payment->id}/refunds", refundBody([$ticketId], 'refund-retry'))
        ->assertStatus(202);
});

it('ignores refund events that do not carry our metadata', function () {
    [, , $ticketType] = publishedEventWithTickets();
    [$order] = paidOrder(User::factory()->create(), $ticketType, 1);

    processStripeEvent(stripeEvent('evt_manual', 'refund.updated', ['id' => 're_dashboard', 'status' => 'succeeded']));

    expect($order->fresh()->status)->toBe(StatusOrderEnum::PAID);
});
