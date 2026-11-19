<?php

namespace Tests\Feature\Api;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_book_more_tickets_than_available(): void
    {
        $user = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'status' => EventStatus::Published,
            ]);
        $ticketType = TicketType::factory()
            ->create(
                [
                    'event_id' => $event->id,
                    'quantity' => 100,
                ]
            );
        Booking::factory()
            ->create([
                'user_id' => $user->id,
                'ticket_type_id' => $ticketType->id,
                'quantity' => 98,
                'status' => BookingStatus::Confirmed,
            ]);
        Sanctum::actingAs($user);

        $response = $this->postJson("/api/ticket-types/{$ticketType->id}/bookings", [
            'customer_email' => $user->email,
            'quantity' => 3,
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_user_can_book_when_tickets_are_available(): void
    {
        $user = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'status' => EventStatus::Published,
            ]);
        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 100,
                'price_cents' => 8000,
            ]);
        Booking::factory()
            ->create([
                'user_id' => $user->id,
                'ticket_type_id' => $ticketType->id,
                'quantity' => 98,
                'status' => BookingStatus::Confirmed,
            ]);
        Sanctum::actingAs($user);

        $response = $this->postJson("/api/ticket-types/{$ticketType->id}/bookings", [
            'customer_email' => $user->email,
            'quantity' => 2,
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseHas('bookings', [
            'user_id' => $user->id,
            'ticket_type_id' => $ticketType->id,
            'customer_email' => $user->email,
            'quantity' => 2,
            'unit_price_cents' => 8000,
            'status' => BookingStatus::Confirmed->value,
        ]);

        $response->assertJsonPath('booking.ticket_type_id', $ticketType->id)
            ->assertJsonPath('booking.customer_email', $user->email)
            ->assertJsonPath('booking.quantity', 2)
            ->assertJsonPath('booking.unit_price_cents', 8000)
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value);
    }

    public function test_cancelled_booking_releases_tickets(): void
    {
        $user = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'status' => EventStatus::Published,
            ]);
        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 100,
            ]);
        Sanctum::actingAs($user);

        $firstBooking = $this->postJson("/api/ticket-types/{$ticketType->id}/bookings", [
            'customer_email' => $user->email,
            'quantity' => 100,
        ]);
        $firstBooking->assertCreated()
            ->assertJsonPath('booking.quantity', 100)
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value);
        $bookingId = $firstBooking->json('booking.id');

        $this->patchJson("/api/bookings/{$bookingId}/cancel")
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Cancelled->value);

        $this->postJson("/api/ticket-types/{$ticketType->id}/bookings", [
            'customer_email' => $user->email,
            'quantity' => 100,
        ])
            ->assertCreated()
            ->assertJsonPath('booking.quantity', 100)
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value);

        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseHas('bookings', [
            'id' => $bookingId,
            'status' => BookingStatus::Cancelled->value,
            'quantity' => 100,
        ]);
        $this->assertDatabaseHas('bookings', [
            'ticket_type_id' => $ticketType->id,
            'status' => BookingStatus::Confirmed->value,
            'quantity' => 100,
        ]);
    }

    public function test_user_cannot_book_tickets_for_draft_event(): void
    {
        $user = User::factory()
            ->create();

        $event = Event::factory()
            ->create(
                [
                    'user_id' => $user->id,
                    'status' => EventStatus::Draft,
                ]
            );

        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 100,
            ]);

        Sanctum::actingAs($user);
        $response = $this->postJson("/api/ticket-types/{$ticketType->id}/bookings", [
            'customer_email' => $user->email,
            'quantity' => 2,
        ]);
        $response->assertConflict()
            ->assertJsonPath(
                'message',
                'Event not available for booking.'
            );

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_user_cannot_book_tickets_for_cancelled_event(): void
    {
        $user = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $user->id,
                'status' => EventStatus::Cancelled,
            ]);
        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 100,
            ]);
        Sanctum::actingAs($user);
        $response = $this->postJson("/api/ticket-types/{$ticketType->id}/bookings", [
            'customer_email' => $user->email,
            'quantity' => 2,
        ]);
        $response->assertConflict()
            ->assertJsonPath(
                'message',
                'Event not available for booking.'
            );
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Cancelled->value,
        ]);
    }
}
