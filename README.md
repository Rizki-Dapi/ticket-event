# Ticket Event API

A REST API for selling event tickets, built with **Laravel 13** and **PHP 8.3**.
Organizers create events and ticket types, admins review and publish them, customers buy tickets
and pay through **Stripe Checkout**, and organizers check tickets in at the gate.

> **Interactive API docs:** start the app and open `http://localhost:8000/swagger` (local environment only).
> The OpenAPI 3 spec lives in [`resources/swagger/openapi.json`](resources/swagger/openapi.json) and lists every endpoint
> together with *all* of its 4xx error scenarios.

## Features

- **Authentication** with JWT. Registration and login on a new device are protected by an e-mailed one-time password (OTP);
  a device is trusted for 30 days after verification.
- **Three roles** (`customer`, `organizer`, `admin`) enforced with Laravel Policies, plus ownership checks.
- **Event lifecycle**: draft → pending review → published → maintenance, with admin approval.
- **Ticketing without overselling**: stock is reserved atomically when an order is created and released if the order is cancelled or expires.
- **Stripe payments** through Laravel Cashier: Checkout sessions, signed webhooks, late-payment handling and refunds (per ticket).
- **Idempotent by design**: orders, refunds and Stripe webhook events can be retried safely.
- **Sales reports** for organizers, including *unmet demand* (requests rejected because a ticket type was sold out).
- **Scheduled maintenance**: expiring unpaid orders and purging old soft-deleted users and events.

## Tech stack

| Concern | Technology |
|---|---|
| Framework | Laravel 13, PHP 8.3 |
| Main database | PostgreSQL |
| Cache, OTP codes, rate limiting | Redis |
| Activity / system logs | MongoDB (`mongodb/laravel-mongodb`) |
| Auth | JWT (`tymon/jwt-auth`) |
| Payments | Stripe via `laravel/cashier` |
| Queue & scheduler | Database queue, Laravel scheduler |
| Tests | Pest 4 |
| API docs | OpenAPI 3 + `wotz/laravel-swagger-ui` |

## Architecture at a glance

```mermaid
flowchart LR
    Client --> Routes["routes/api.php"]
    Routes --> MW["Middleware<br/>(JWT, throttle)"]
    MW --> Controller
    Controller --> Request["FormRequest<br/>(validation)"]
    Controller --> Policy["Policy<br/>(who may do this?)"]
    Controller --> Service["Service<br/>(business rules)"]
    Service --> Repository["Repository<br/>(database access)"]
    Repository --> DB[("PostgreSQL")]
    Service --> Cache[("Redis")]
    Service --> Stripe["Stripe"]
    Controller --> Resource["API Resource<br/>(JSON shape)"]
```

Controllers stay thin. Business rules live in `app/Services`, database queries in `app/Repositories`
(bound to interfaces in `AppServiceProvider`). New to the codebase? Start with the
[learning guide](docs/PANDUAN_BELAJAR.md) (in Indonesian).

## Getting started

### Requirements

- PHP 8.3+ with the `redis` (phpredis) and `mongodb` extensions
- Composer
- PostgreSQL, Redis and MongoDB
- [Stripe CLI](https://stripe.com/docs/stripe-cli) (to receive webhooks locally)
- A local mail catcher such as Mailpit or Mailtrap (for OTP e-mails)

### Installation

```bash
git clone <your-repository-url> ticket-event
cd ticket-event

composer install
cp .env.example .env
php artisan key:generate
php artisan jwt:secret

# create the databases first: ticket_event (and ticket_event_test for the test suite)
php artisan migrate
php artisan db:seed --class=RoleSeeder          # run once: creates customer / organizer / admin
php artisan db:seed --class=ManualTestSeeder    # optional demo data (see below)
php artisan storage:link
```

Then edit `.env`: database, Redis, MongoDB, mail, `FRONTEND_URL`, and your Stripe **test** keys.
Orders stay payable for `ORDER_TTL_MINUTES` (default 15) before they expire.

### Running the app

Run these in separate terminals:

```bash
php artisan serve                 # the API on http://localhost:8000
php artisan queue:work            # sends refunds, expires Stripe sessions
php artisan schedule:work         # runs orders:expire every minute and the purge commands
stripe listen --forward-to localhost:8000/stripe/webhook
```

`stripe listen` prints a `whsec_...` secret. Put it in `STRIPE_WEBHOOK_SECRET` and run `php artisan config:clear`.

### Demo data

`ManualTestSeeder` is safe to run more than once. It creates users (all with the password `password`), categories,
events in every status, ticket types and pending / cancelled / paid orders.

| Role | E-mail |
|---|---|
| admin | `admin@example.test` |
| organizer | `organizer@example.test`, `organizer2@example.test` |
| customer | `customer@example.test`, `customer2@example.test` |

To skip the login and OTP steps while exploring in Swagger UI, print a token and paste it into **Authorize**:

```bash
php artisan dev:token customer@example.test      # local and testing environments only
```

## Authentication flows

**New customer:** `POST /api/auth/register` → an OTP is e-mailed → `POST /api/auth/register/verify-otp`
returns the access token and a `device_token` (no separate login call).

**Returning user:** `POST /api/auth/login`. From a trusted device (send the `device_token`) you get a token straight away;
otherwise an OTP is e-mailed and you finish with `POST /api/auth/login/verify-otp`.

Send the token on protected routes as `Authorization: Bearer <access_token>`.

## Roles

| Role | Can do |
|---|---|
| `customer` | Browse events, create and cancel own orders, pay, view tickets, request refunds |
| `organizer` | Create and edit own events and ticket types, submit events for review, check tickets in, read reports |
| `admin` | Manage admins/organizers and categories, approve or reject events, list all orders and events |

## Domain model

```mermaid
stateDiagram-v2
    direction LR
    [*] --> draft
    draft --> pending_review: organizer submits
    rejected --> pending_review: organizer resubmits
    pending_review --> published: admin approves
    pending_review --> rejected: admin rejects
    published --> maintenance: organizer
    maintenance --> published: organizer resumes
```

The status rules (`StatusEventEnum::allowedTransitions()`) also allow `cancelled` and `pending_review → draft`, but no endpoint uses them yet.

```mermaid
stateDiagram-v2
    direction LR
    [*] --> pending: order created, stock reserved
    pending --> paid: Stripe webhook confirms payment
    pending --> cancelled: customer cancels
    pending --> expired: not paid in time (scheduler)
    expired --> paid: late payment and stock still available
```

If a payment arrives for an expired order and the stock is gone, the payment is put on hold and refunded automatically.

## Useful commands

| Command | What it does |
|---|---|
| `php artisan orders:expire` | Expires unpaid orders past `expires_at` and releases their stock (scheduled every minute) |
| `php artisan users:purge-trashed-users` | Permanently deletes users soft-deleted over a month ago (keeps users that still have orders or tickets) |
| `php artisan events:purge-trashed-events` | Same for events (keeps events that have orders) |
| `php artisan dev:token {email}` | Prints a JWT for a user (local/testing only) |
| `php artisan schedule:list` | Shows the scheduled jobs |

## Testing

```bash
./vendor/bin/pest --compact
```

Tests run against a separate PostgreSQL database (`ticket_event_test`, configured in `.env.testing`) with the array cache,
sync queue and array mailer, so they never touch your development data.
Some behaviour needs real services or long-running commands and is easier to check by hand:
see [`docs/MANUAL_TESTING.md`](docs/MANUAL_TESTING.md).

## Project structure

```
app/
  Console/Commands/     artisan commands (orders:expire, purge commands, dev:token)
  Enums/                roles and statuses
  Exceptions/           domain exceptions that render their own HTTP response
  Http/
    Controllers/Api/    thin controllers
    Middleware/         JWT middleware, API headers
    Requests/           form validation
    Resources/          JSON response shapes
  Jobs/                 queued jobs (refunds, expiring Stripe sessions)
  Listeners/            Stripe webhook listener
  Models/               Eloquent models
  Policies/             authorization rules
  Repositories/         database access, behind interfaces
  Services/             business logic (Catalog, Order, Payment, Stock)
database/               migrations, factories, seeders
docs/                   learning guide (Indonesian) and manual testing guide
resources/swagger/      OpenAPI spec
routes/                 api.php and console.php (scheduler)
tests/                  Pest feature tests
```

## Documentation

- [Learning guide](docs/PANDUAN_BELAJAR.md) (Indonesian): how the code fits together, explained from the basics
- [Manual testing guide](docs/MANUAL_TESTING.md)
- [OpenAPI spec](resources/swagger/openapi.json) (or `/swagger` while running locally)

## License

Released under the [MIT license](https://opensource.org/licenses/MIT).
