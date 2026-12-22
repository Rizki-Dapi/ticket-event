<?php

namespace Database\Seeders;

use App\Enums\StatusOrderEnum;
use App\Enums\StatusPaymentEnum;
use App\Models\Category;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\Seeder;

class ManualTestSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('ManualTestSeeder must not run in production.');

            return;
        }

        $admin = $this->user('admin@example.test', 'Admin Test', 'admin');
        $organizer = $this->user('organizer@example.test', 'Organizer One', 'organizer');
        $organizer2 = $this->user('organizer2@example.test', 'Organizer Two', 'organizer');
        $customer = $this->user('customer@example.test', 'Customer One', 'customer');
        $customer2 = $this->user('customer2@example.test', 'Customer Two', 'customer');
        $this->user('unverified@example.test', 'Unverified User', 'customer', verified: false);

        $music = $this->category('Music', 'music');
        $sports = $this->category('Sports', 'sports');
        $conference = $this->category('Conference', 'conference');

        $rock = $this->event('seed-rock-night', 'Rock Night', $organizer, $music, 'published', 'Surabaya');
        $jazz = $this->event('seed-jazz-evening', 'Jazz Evening', $organizer2, $music, 'published', 'Bandung');
        $this->event('seed-marathon', 'City Marathon', $organizer, $sports, 'draft', 'Jakarta');
        $this->event('seed-tech-summit', 'Tech Summit', $organizer, $conference, 'pending', 'Jakarta');
        $this->event('seed-rejected-fest', 'Rejected Fest', $organizer, $music, 'rejected', 'Semarang');
        $this->event('seed-paused-show', 'Paused Show', $organizer, $music, 'maintenance', 'Surabaya');

        $regular = $this->ticketType($rock, 'Regular', 100000, 100);
        $vip = $this->ticketType($rock, 'VIP', 250000, 20);
        $this->ticketType($rock, 'Sold Out', 150000, 5, sold: 5);
        $this->ticketType($rock, 'Early Bird (paused)', 80000, 30, maintenance: true);
        $jazzTicket = $this->ticketType($jazz, 'General', 120000, 50);

        $pending = $this->pendingOrder($customer, $rock, $regular, 2);
        $this->pendingOrder($customer2, $jazz, $jazzTicket, 1);
        $this->cancelledOrder($customer, $rock, $vip, 1);
        $paid = $this->paidOrder($customer, $rock, $regular, 2);
        $this->paidOrder($customer2, $rock, $vip, 1);

        $this->command?->table(
            ['Role', 'Email', 'Password', 'ID'],
            collect([$admin, $organizer, $organizer2, $customer, $customer2])->map(fn(User $u) => [
                $u->role?->name?->value,
                $u->email,
                'password',
                $u->id,
            ])->all(),
        );

        $this->command?->table(['What', 'ID / value'], [
            ['Published event (Rock Night) id', $rock->id],
            ['Published event slug', $rock->slug],
            ['Ticket type Regular id', $regular->id],
            ['Ticket type VIP id', $vip->id],
            ['Pending order id (customer@)', $pending->id],
            ['Paid order id (customer@)', $paid->id],
            ['Paid payment id (for refunds)', Payment::where('order_id', $paid->id)->value('id')],
        ]);
    }

    private function user(string $email, string $name, string $role, bool $verified = true): User
    {
        $existing = User::where('email', $email)->first();

        if ($existing) {
            return $existing;
        }

        $factory = match ($role) {
            'admin' => User::factory()->admin(),
            'organizer' => User::factory()->organizer(),
            default => User::factory()->customer(),
        };

        if (! $verified) {
            $factory = $factory->unverified();
        }

        return $factory->create(['email' => $email, 'name' => $name]);
    }

    private function category(string $name, string $slug): Category
    {
        return Category::where('slug', $slug)->first()
            ?? Category::factory()->create(['name' => $name, 'slug' => $slug]);
    }

    private function event(string $slug, string $title, User $owner, Category $category, string $state, string $city): Event
    {
        $existing = Event::withTrashed()->where('slug', $slug)->first();

        if ($existing) {
            return $existing;
        }

        $factory = Event::factory()->ownedBy($owner);

        $factory = match ($state) {
            'draft' => $factory->draft(),
            'pending' => $factory->pendingReview(),
            'rejected' => $factory->rejected(),
            'maintenance' => $factory->maintenance(),
            default => $factory,
        };

        return $factory->create([
            'slug' => $slug,
            'title' => $title,
            'category_id' => $category->id,
            'city' => $city,
        ]);
    }

    private function ticketType(Event $event, string $name, int $price, int $quota, int $sold = 0, bool $maintenance = false): TicketType
    {
        $existing = TicketType::where('event_id', $event->id)->where('name', $name)->first();

        if ($existing) {
            return $existing;
        }

        $factory = TicketType::factory();

        if ($maintenance) {
            $factory = $factory->maintenance();
        }

        return $factory->create([
            'event_id' => $event->id,
            'name' => $name,
            'price' => $price,
            'quota' => $quota,
            'reserved' => 0,
            'sold' => $sold,
            'max_per_order' => 4,
        ]);
    }

    private function pendingOrder(User $customer, Event $event, TicketType $ticketType, int $quantity): Order
    {
        $key = "seed-pending-{$customer->id}-{$ticketType->id}";

        if ($order = Order::where('idempotency_key', $key)->first()) {
            return $order;
        }

        $order = $this->makeOrder($customer, $event, $ticketType, $quantity, $key, [
            'expires_at' => now()->addHours(12),
        ]);

        $ticketType->increment('reserved', $quantity);

        return $order;
    }

    private function cancelledOrder(User $customer, Event $event, TicketType $ticketType, int $quantity): Order
    {
        $key = "seed-cancelled-{$customer->id}-{$ticketType->id}";

        return Order::where('idempotency_key', $key)->first()
            ?? $this->makeOrder($customer, $event, $ticketType, $quantity, $key, [
                'status' => StatusOrderEnum::CANCELLED,
                'cancel_reason' => 'Seeded cancelled order',
            ]);
    }

    private function paidOrder(User $customer, Event $event, TicketType $ticketType, int $quantity): Order
    {
        $key = "seed-paid-{$customer->id}-{$ticketType->id}";

        if ($order = Order::where('idempotency_key', $key)->first()) {
            return $order;
        }

        $order = $this->makeOrder($customer, $event, $ticketType, $quantity, $key, [
            'status' => StatusOrderEnum::PAID,
            'paid_at' => now(),
            'expires_at' => now()->addMinutes(15),
        ]);

        $item = OrderItem::where('order_id', $order->id)->first();

        Payment::factory()->create([
            'order_id' => $order->id,
            'provider_ref' => 'cs_seed_' . $order->id,
            'provider_payment_id' => 'pi_seed_' . $order->id,
            'amount' => $order->total_amount,
            'currency' => 'idr',
            'status' => StatusPaymentEnum::PAID,
            'payment_url' => null,
            'paid_at' => now(),
        ]);

        Ticket::factory()->count($quantity)->create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'user_id' => $customer->id,
            'event_id' => $event->id,
            'ticket_type_id' => $ticketType->id,
        ]);

        $ticketType->increment('sold', $quantity);

        return $order;
    }

    private function makeOrder(User $customer, Event $event, TicketType $ticketType, int $quantity, string $key, array $overrides = []): Order
    {
        $total = $ticketType->price * $quantity;

        $order = Order::factory()->create(array_merge([
            'user_id' => $customer->id,
            'event_id' => $event->id,
            'total_amount' => $total,
            'idempotency_key' => $key,
        ], $overrides));

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
            'quantity' => $quantity,
            'unit_price' => $ticketType->price,
            'subtotal' => $total,
        ]);

        return $order;
    }
}
