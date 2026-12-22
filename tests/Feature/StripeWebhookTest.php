<?php

use App\Enums\StatusOrderEnum;
use App\Enums\StatusPaymentEnum;
use App\Jobs\RefundPaymentJob;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/*
 | Webhook diproses lewat StripeWebhookProcessorService langsung (tanpa HTTP), sehingga tes tidak
 | bergantung pada bagaimana event Cashier tersambung ke listener.
 | Queue di-fake: RefundPaymentJob tidak pernah memanggil Stripe.
 */

beforeEach(fn () => Queue::fake());

it('confirms a pending order, converts reserved stock to sold and issues the tickets', function () {
    [,, $ticketType] = publishedEventWithTickets(quota: 10);
    $customer = User::factory()->create();
    $order = placeOrder($customer, $ticketType, 2);
    $payment = paymentFor($order);

    processStripeEvent(paidSessionEvent($payment));

    $ticketType->refresh();
    expect($order->fresh()->status)->toBe(StatusOrderEnum::PAID)
        ->and($order->tickets()->count())->toBe(2)
        ->and($order->tickets()->where('status', StatusOrderEnum::ISSUED->value)->count())->toBe(2)
        ->and([$ticketType->reserved, $ticketType->sold])->toBe([0, 2])
        ->and($payment->fresh()->status)->toBe(StatusPaymentEnum::SUCCESS)
        ->and($payment->fresh()->provider_payment_id)->toBe('pi_test_1');
});

it('processes the same Stripe event only once', function () {
    [,, $ticketType] = publishedEventWithTickets(quota: 10);
    $order = placeOrder(User::factory()->create(), $ticketType, 2);
    $payment = paymentFor($order);
    $event = paidSessionEvent($payment, 'evt_same');

    processStripeEvent($event);
    processStripeEvent($event);   // Stripe mengirim ulang

    $ticketType->refresh();
    expect($order->tickets()->count())->toBe(2)
        ->and([$ticketType->reserved, $ticketType->sold])->toBe([0, 2]);
    $this->assertDatabaseCount('payment_webhook_events', 1);
});

it('does not confirm anything for an unpaid checkout session (async payment methods)', function () {
    [,, $ticketType] = publishedEventWithTickets(quota: 10);
    $order = placeOrder(User::factory()->create(), $ticketType, 1);
    $payment = paymentFor($order);

    processStripeEvent(stripeEvent('evt_unpaid', 'checkout.session.completed', [
        'id' => $payment->provider_ref,
        'payment_status' => 'unpaid',
        'payment_intent' => 'pi_async',
    ]));

    expect($order->fresh()->status)->toBe(StatusOrderEnum::PENDING)
        ->and($order->tickets()->count())->toBe(0);
});

it('marks the payment expired when Stripe expires the checkout session', function () {
    [,, $ticketType] = publishedEventWithTickets();
    $payment = paymentFor(placeOrder(User::factory()->create(), $ticketType));

    processStripeEvent(stripeEvent('evt_exp', 'checkout.session.expired', ['id' => $payment->provider_ref]));

    expect($payment->fresh()->status)->toBe(StatusPaymentEnum::EXPIRED);
});

it('confirms a late payment when the stock can be reserved again', function () {
    [,, $ticketType] = publishedEventWithTickets(quota: 5);
    $order = placeOrder(User::factory()->create(), $ticketType, 2);
    $payment = paymentFor($order);

    expireOverdueOrders();
    expect($order->fresh()->status)->toBe(StatusOrderEnum::EXPIRED)
        ->and($ticketType->fresh()->reserved)->toBe(0);

    processStripeEvent(paidSessionEvent($payment));

    $ticketType->refresh();
    expect($order->fresh()->status)->toBe(StatusOrderEnum::PAID)
        ->and($order->tickets()->count())->toBe(2)
        ->and([$ticketType->reserved, $ticketType->sold])->toBe([0, 2]);
    Queue::assertNotPushed(RefundPaymentJob::class);
});

it('refunds instead of issuing tickets when a late payment finds the stock gone', function () {
    [,, $ticketType] = publishedEventWithTickets(quota: 2);
    $late = placeOrder(User::factory()->create(), $ticketType, 2);   // 1. A menahan 2 tiket
    $latePayment = paymentFor($late);

    expireOverdueOrders();                                           // 2. order A kedaluwarsa, 2 tiket dilepas

    $buyer = placeOrder(User::factory()->create(), $ticketType, 2);  // 3. B mengambil stok yang sama
    processStripeEvent(paidSessionEvent(paymentFor($buyer), 'evt_buyer', 'pi_buyer'));

    processStripeEvent(paidSessionEvent($latePayment, 'evt_late', 'pi_late'));   // 4. pembayaran A baru datang

    $ticketType->refresh();
    expect($late->fresh()->status)->toBe(StatusOrderEnum::EXPIRED)   // order A tidak menjadi paid
        ->and($late->tickets()->count())->toBe(0)                    // tidak ada tiket terbit
        ->and($buyer->fresh()->status)->toBe(StatusOrderEnum::PAID)
        ->and([$ticketType->reserved, $ticketType->sold])->toBe([0, 2])   // stok B tidak terganggu
        ->and($latePayment->fresh()->status)->toBe(StatusPaymentEnum::REFUNDPENDING);

    $refund = Refund::where('payment_id', $latePayment->id)->firstOrFail();
    expect($refund->status)->toBe(StatusPaymentEnum::PENDING)
        ->and($refund->tickets()->count())->toBe(0);                 // refund penuh, bukan per tiket
    Queue::assertPushed(RefundPaymentJob::class, 1);
});

it('schedules only one refund even when several events arrive for the same late payment', function () {
    [,, $ticketType] = publishedEventWithTickets(quota: 1);
    $late = placeOrder(User::factory()->create(), $ticketType, 1);
    $latePayment = paymentFor($late);
    expireOverdueOrders();
    processStripeEvent(paidSessionEvent(paymentFor(placeOrder(User::factory()->create(), $ticketType, 1)), 'evt_buyer', 'pi_buyer'));

    processStripeEvent(paidSessionEvent($latePayment, 'evt_1', 'pi_late'));
    processStripeEvent(paidSessionEvent($latePayment, 'evt_1', 'pi_late'));            // event id sama
    processStripeEvent(stripeEvent('evt_2', 'checkout.session.async_payment_succeeded', [   // event lain, session sama
        'id' => $latePayment->provider_ref,
        'payment_intent' => 'pi_late',
    ]));

    Queue::assertPushed(RefundPaymentJob::class, 1);
    expect(Refund::where('payment_id', $latePayment->id)->count())->toBe(1);
});

it('keeps the order paid when a second payment arrives for an already paid order', function () {
    [,, $ticketType] = publishedEventWithTickets(quota: 5);
    $order = placeOrder(User::factory()->create(), $ticketType, 1);
    $first = paymentFor($order);
    $second = paymentFor($order);

    processStripeEvent(paidSessionEvent($first, 'evt_first', 'pi_first'));
    processStripeEvent(paidSessionEvent($second, 'evt_second', 'pi_second'));

    expect($order->fresh()->status)->toBe(StatusOrderEnum::PAID)
        ->and($order->tickets()->count())->toBe(1)                       // tiket tidak ganda
        ->and($second->fresh()->status)->toBe(StatusPaymentEnum::REFUNDPENDING);
    Queue::assertPushed(RefundPaymentJob::class, 1);
});
