<?php

namespace Tests\Feature\Services;

use App\Enums\EventStatus;
use App\Exceptions\EventAlreadyCancelledException;
use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use App\Services\EventCancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventCancellationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_cancels_event_and_its_booking(): void
    {
        $event = Event::factory()
            ->create([
                'status' => EventStatus::Published,
            ]);

        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
            ]);

        $booking = Booking::factory()
            ->create([
                'ticket_type_id' => $ticketType->id,
                'status' => 'confirmed',
            ]);

        $service = app(EventCancellationService::class);
        $cancelledEvent = $service->cancel($event);

        $this->assertSame(EventStatus::Cancelled, $cancelledEvent->status);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_service_rejects_already_cancelled_event(): void
    {
        $event = Event::factory()
            ->create(['status' => EventStatus::Cancelled]);

        $this->expectException(EventAlreadyCancelledException::class);
        app(EventCancellationService::class)->cancel($event);
    }
}
