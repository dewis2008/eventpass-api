<?php

namespace Tests\Feature\Api;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_request_with_same_key_creates_only_one_booking(): void
    {
        $user = User::factory()->create();

        $event = Event::factory()->create([
            'status' => EventStatus::Published,
            'capacity' => 10,
        ]);

        $ticketType = TicketType::factory()->create([
            'event_id' => $event->id,
            'quantity' => 10,
            'price_cents' => 8000,
        ]);

        Sanctum::actingAs($user);

        $url = "/api/ticket-types/{$ticketType->id}/bookings";

        $data = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $headers = [
            'Idempotency-Key' => 'test-booking-123',
        ];

        $first = $this->postJson($url, $data, $headers);
        $second = $this->postJson($url, $data, $headers);

        $first->assertCreated();
        $second->assertCreated();

        $firstBookingId = $first->json('booking.id');
        $secondBookingId = $second->json('booking.id');

        $this->assertNotNull($firstBookingId);
        $this->assertSame($firstBookingId, $secondBookingId);

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_same_key_with_different_payload_returns_conflict(): void
    {
        $user = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'status' => EventStatus::Published,
                'capacity' => 10,
            ]);

        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 10,
                'price_cents' => 8000,
            ]);

        Sanctum::actingAs($user);

        $url = "/api/ticket-types/{$ticketType->id}/bookings";

        $headers = [
            'Idempotency-Key' => 'test-booking-123',
        ];

        $firstData = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $secondData = [
            'customer_email' => $user->email,
            'quantity' => 3,
        ];

        $first = $this->postJson($url, $firstData, $headers);
        $second = $this->postJson($url, $secondData, $headers);

        $first->assertCreated();
        $second->assertConflict();

        $firstBookingId = $first->json('booking.id');

        $this->assertNotNull($firstBookingId);

        $this->assertDatabaseCount('bookings', 1);

        $this->assertDatabaseHas('bookings', [
            'id' => $firstBookingId,
            'user_id' => $user->id,
            'ticket_type_id' => $ticketType->id,
            'quantity' => 2,
            'status' => 'confirmed',
        ]);
    }
}
