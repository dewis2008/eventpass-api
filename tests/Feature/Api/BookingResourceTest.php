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

class BookingResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_booking_returns_resource(): void
    {
        $customer = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $customer->id,
                'capacity' => 100,
                'status' => EventStatus::Published,
            ]);
        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'name' => 'Test Ticket Type',
                'price_cents' => 5000,
                'quantity' => 10,
            ]);

        Sanctum::actingAs($customer);
        $response = $this->postJson("/api/ticket-types/{$ticketType->id}/bookings", [
            'customer_email' => $customer->email,
            'quantity' => 2,
        ]);
        $response->assertCreated();

        $response->assertJsonPath('booking.quantity', 2)
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value)
            ->assertJsonPath('booking.unit_price_cents', 5000);

        $response->assertJsonPath(
            'booking.customer_email',
            $customer->email
        );
        $response->assertJsonMissingPath('booking.user_id');
        $response->assertJsonPath(
            'booking.ticket_type_id',
            $ticketType->id
        );

        $this->assertDatabaseHas('bookings', [
            'ticket_type_id' => $ticketType->id,
            'customer_email' => $customer->email,
            'user_id' => $customer->id,
            'quantity' => 2,
            'unit_price_cents' => 5000,
            'status' => BookingStatus::Confirmed->value,
        ]);

    }

    public function test_cancel_booking_returns_resource(): void
    {
        $user = User::factory()
            ->create();

        $booking = Booking::factory()
            ->create([
                'user_id' => $user->id,
                'status' => BookingStatus::Confirmed,
            ]);

        Sanctum::actingAs($user);

        $response = $this->patchJson(
            "/api/bookings/{$booking->id}/cancel"
        );

        $response->assertOk()
            ->assertJsonPath('booking.id', $booking->id)
            ->assertJsonPath('booking.status', BookingStatus::Cancelled->value)
            ->assertJsonPath('booking.customer_email', $booking->customer_email)
            ->assertJsonMissingPath('booking.user_id')
            ->assertJsonMissingPath('booking.created_at');
    }

    public function test_cannot_cancel_already_cancelled_booking(): void
    {
        $user = User::factory()
            ->create();

        $booking = Booking::factory()
            ->create([
                'user_id' => $user->id,
                'status' => BookingStatus::Cancelled,
            ]);

        Sanctum::actingAs($user);

        $response = $this->patchJson(
            "/api/bookings/{$booking->id}/cancel"
        );

        $response->assertConflict();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
    }
}
