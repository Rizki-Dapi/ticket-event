<?php

use App\Models\StockRejection;
use App\Models\User;

it('shows the sales report to the owning organizer and to admins only', function () {
    [$organizer, $event] = publishedEventWithTickets();

    actingAsApi($organizer)->getJson("/api/reports/events/{$event->id}")->assertOk();
    actingAsApi(User::factory()->admin()->create())->getJson("/api/reports/events/{$event->id}")->assertOk();
    actingAsApi(User::factory()->organizer()->create())->getJson("/api/reports/events/{$event->id}")->assertForbidden();
    actingAsApi(User::factory()->create())->getJson("/api/reports/events/{$event->id}")->assertForbidden();
});

it('requires authentication for reports', function () {
    [, $event] = publishedEventWithTickets();

    $this->getJson("/api/reports/events/{$event->id}")->assertUnauthorized();
});

it('reports sold tickets, revenue and remaining stock', function () {
    [$organizer, $event, $ticketType] = publishedEventWithTickets(quota: 10, price: 50);
    paidOrder(User::factory()->create(), $ticketType, 2);
    placeOrder(User::factory()->create(), $ticketType, 1);   // masih pending: reserved, belum pendapatan

    $report = actingAsApi($organizer)->getJson("/api/reports/events/{$event->id}")->assertOk()->json('data');

    expect($report['summary']['sold'])->toBe(2)
        ->and($report['summary']['reserved'])->toBe(1)
        ->and($report['summary']['available'])->toBe(7)
        ->and($report['summary']['revenue'])->toBe('100.00')
        ->and($report['summary']['refunded_amount'])->toBe('0.00')
        ->and($report['tickets'])->toHaveCount(1);
});

it('counts unmet demand per unique buyer and ignores buyers who eventually bought', function () {
    [$organizer, $event, $ticketType] = publishedEventWithTickets(quota: 10, price: 50);
    [$a, $b, $c] = User::factory()->count(3)->create();

    foreach ([[$a, 3], [$a, 1], [$b, 2], [$c, 1]] as [$user, $quantity]) {
        StockRejection::factory()->create([
            'ticket_type_id' => $ticketType->id, 'user_id' => $user->id, 'requested_quantity' => $quantity,
        ]);
    }
    paidOrder($c, $ticketType, 1);   // C akhirnya berhasil membeli

    $summary = actingAsApi($organizer)->getJson("/api/reports/events/{$event->id}")->json('data.summary');

    expect($summary['unmet_demand_users'])->toBe(2)            // A (maks 3) dan B (2)
        ->and($summary['unmet_demand_quantity'])->toBe(5)
        ->and($summary['estimated_demand_quantity'])->toBe(1 + 0 + 5);   // terjual 1 + reserved 0 + tak terpenuhi 5
});

it('shows stock rejections to the owner only', function () {
    [$organizer, $event, $ticketType] = publishedEventWithTickets();
    StockRejection::factory()->create(['ticket_type_id' => $ticketType->id]);

    actingAsApi($organizer)->getJson("/api/reports/events/{$event->id}/stock-rejections")->assertOk();
    actingAsApi($organizer)->getJson("/api/reports/ticket-types/{$ticketType->id}/stock-rejections")->assertOk();

    $other = User::factory()->organizer()->create();
    actingAsApi($other)->getJson("/api/reports/events/{$event->id}/stock-rejections")->assertForbidden();
    actingAsApi($other)->getJson("/api/reports/ticket-types/{$ticketType->id}/stock-rejections")->assertForbidden();
});
