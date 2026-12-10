# EventPass API

EventPass is a Laravel 13 JSON API for managing events and booking tickets. Event owners can create and publish events, allocate ticket inventory, and cancel events. Attendees can browse events, book available tickets, and manage their own bookings.

## Run locally

You need PHP 8.5.12 or later in the 8.x series, Composer, and the `pdo_sqlite` extension for the default local database.

Run these commands from a fresh checkout.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

The API is available at `http://localhost:8000/api`. Try `curl http://localhost:8000/api/events` to list events.

## API routes

Send `Accept: application/json` with requests and `Content-Type: application/json` when sending a JSON body. Register with `POST /api/register`, then log in with `POST /api/login`. Pass the returned `token` as `Authorization: Bearer <token>` on routes that require authentication.

| Method | Path | Access | Purpose |
| --- | --- | --- | --- |
| `POST` | `/api/register` | Public | Register with `name`, `email`, `password`, and `password_confirmation` |
| `POST` | `/api/login` | Public | Get a Sanctum token with `email` and `password` |
| `GET` | `/api/me`, `/api/user` | Authenticated | Get the current user |
| `GET` | `/api/events` | Public | List events |
| `GET` | `/api/events/{event}` | Public | Get an event |
| `POST` | `/api/events` | Authenticated | Create a draft with `title`, a future `starts_at`, `capacity`, and an optional `description` |
| `PUT`, `PATCH` | `/api/events/{event}` | Event owner | Update an event |
| `DELETE` | `/api/events/{event}` | Event owner | Delete an event |
| `POST` | `/api/events/{event}/ticket-types` | Event owner | Add a ticket type with `name`, `price_cents`, and `quantity` |
| `PATCH` | `/api/events/{event}/publish` | Event owner | Publish a draft event |
| `PATCH` | `/api/events/{event}/cancel` | Event owner | Cancel an event and its confirmed bookings |
| `POST` | `/api/ticket-types/{ticketType}/bookings` | Authenticated | Book tickets with `customer_email` and `quantity` |
| `GET` | `/api/bookings/{booking}` | Booking owner | Get a booking |
| `PATCH` | `/api/bookings/{booking}/cancel` | Booking owner | Cancel a booking and release its tickets |

## Booking tickets

Create an event, add a ticket type within the event's capacity, and publish the event before booking. Replace `1` with the ID returned when you create the ticket type, and set `TOKEN` to your login token.

```bash
curl -X POST http://localhost:8000/api/ticket-types/1/bookings \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Idempotency-Key: booking-example-1' \
  -d '{"customer_email":"attendee@example.com","quantity":2}'
```

Use a new `Idempotency-Key` for each intended booking. While the key is stored, retrying with the same user, ticket type, and request data returns the existing booking with `201 Created`. Reusing the key with a different ticket type or request data returns `409 Conflict`. The daily `idempotency:prune` command deletes completed keys whose last update was more than 24 hours ago. Run `php artisan schedule:work` locally to process scheduled commands.

## Booking emails

The API queues booking confirmation and cancellation emails after the database transaction commits. Run `php artisan queue:work` in a separate terminal to process them. The default `MAIL_MAILER=log` writes email content to the application log. Configure your mail transport in `.env` to send email.

## Tests

Create a dedicated MySQL database named `eventpass_test`, make sure PHP has `pdo_mysql`, and configure the connection in `.env.testing`. Use a database reserved for tests because the suite recreates its schema. Run the suite without `--parallel` to include the concurrency tests.

```bash
composer test
```
