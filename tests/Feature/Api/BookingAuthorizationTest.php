<?php

namespace Tests\Feature\Api;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_cancel_another_user_booking(): void
    {
        $owner = User::factory()
            ->create();
        $otherUser = User::factory()
            ->create();

        $event = Event::factory()
            ->create();
        $ticketType = TicketType::factory()
            ->create(
                [
                    'event_id' => $event->id,
                ]
            );
        $booking = Booking::factory()
            ->create(
                [
                    'user_id' => $owner->id,
                    'ticket_type_id' => $ticketType->id,
                    'status' => BookingStatus::Confirmed,
                ]
            );

        Sanctum::actingAs($otherUser);

        $response = $this->patchJson(
            "/api/bookings/{$booking->id}/cancel");

        $response->assertForbidden();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'user_id' => $owner->id,
            'status' => BookingStatus::Confirmed->value,
        ]);
    }

    public function test_user_can_cancel_own_booking(): void
    {
        $user = User::factory()
            ->create();

        $event = Event::factory()
            ->create();
        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
            ]);
        $booking = Booking::factory()
            ->create([
                'user_id' => $user->id,
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);

        Sanctum::actingAs($user);

        $response = $this->patchJson("/api/bookings/{$booking->id}/cancel");

        $response->assertOk();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
    }

    public function test_user_cannot_cancel_booking_twice(): void
    {
        $user = User::factory()
            ->create();
        $event = Event::factory()
            ->create();
        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
            ]);
        $booking = Booking::factory()
            ->create([
                'user_id' => $user->id,
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);

        Sanctum::actingAs($user);

        $this->patchJson("/api/bookings/{$booking->id}/cancel")
            ->assertOk();
        $this->patchJson("/api/bookings/{$booking->id}/cancel")
            ->assertStatus(409);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
    }

    public function test_booking_owner_can_view_own_booking(): void
    {
        $owner = User::factory()
            ->create();

        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'capacity' => 10,
            ]);

        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'name' => 'VIP',
                'quantity' => 1,
            ]);

        $booking = Booking::factory()
            ->create([
                'user_id' => $owner->id,
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);

        Sanctum::actingAs($owner);

        $response = $this->getJson("/api/bookings/{$booking->id}");

        $response->assertOk()
            ->assertJsonPath('booking.id', $booking->id)
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value);
    }

    public function test_other_user_cannot_view_other_user_booking(): void
    {
        $owner = User::factory()
            ->create();

        $otherUser = User::factory()
            ->create();

        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'capacity' => 10,
            ]);

        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'name' => 'VIP',
                'quantity' => 1,
            ]);

        $booking = Booking::factory()
            ->create([
                'user_id' => $owner->id,
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);

        Sanctum::actingAs($otherUser);

        $response = $this->getJson("/api/bookings/{$booking->id}");
        $response->assertForbidden();
    }

    public function test_guest_cannot_view_booking(): void
    {
        $owner = User::factory()
            ->create();

        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'capacity' => 10,
            ]);

        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'name' => 'VIP',
                'quantity' => 1,
            ]);

        $booking = Booking::factory()
            ->create([
                'user_id' => $owner->id,
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);

        $response = $this->getJson("/api/bookings/{$booking->id}");
        $response->assertUnauthorized();
    }

    public function test_event_organizer_cannot_view_customer_booking(): void
    {
        $organizer = User::factory()
            ->create();

        $customer = User::factory()
            ->create();

        $event = Event::factory()
            ->create([
                'user_id' => $organizer->id,
                'capacity' => 10,
            ]);

        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'name' => 'VIP',
                'quantity' => 1,
            ]);

        $booking = Booking::factory()
            ->create([
                'user_id' => $customer->id,
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);

        Sanctum::actingAs($organizer);
        $response = $this->getJson("/api/bookings/{$booking->id}");
        $response->assertForbidden();
    }
}
