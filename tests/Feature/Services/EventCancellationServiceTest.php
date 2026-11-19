<?php

namespace Tests\Feature\Services;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Events\BookingCancelled;
use App\Exceptions\EventAlreadyCancelledException;
use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use App\Services\EventCancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventFacade;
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
                'status' => BookingStatus::Confirmed,
            ]);

        $service = app(EventCancellationService::class);
        $cancelledEvent = $service->cancel($event);

        $this->assertSame(EventStatus::Cancelled, $cancelledEvent->status);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
    }

    public function test_service_rejects_already_cancelled_event(): void
    {
        $event = Event::factory()
            ->create(['status' => EventStatus::Cancelled]);

        $this->expectException(EventAlreadyCancelledException::class);
        app(EventCancellationService::class)->cancel($event);
    }

    public function test_cancelling_event_dispatches_booking_cancelled_for_each_confirmed_booking(): void
    {
        $event = Event::factory()
            ->published()
            ->create(['capacity' => 10]);

        $ticketType = TicketType::factory()
            ->for($event)
            ->create(['quantity' => 10]);

        $bookingA = Booking::factory()
            ->create([
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);

        $bookingB = Booking::factory()
            ->create([
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);

        $alreadyCancelled = Booking::factory()
            ->create([
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Cancelled,
            ]);

        EventFacade::fake([BookingCancelled::class]);

        app(EventCancellationService::class)->cancel($event);

        EventFacade::assertDispatchedTimes(
            BookingCancelled::class,
            2
        );

        foreach ([$bookingA, $bookingB] as $booking) {
            EventFacade::assertDispatched(
                BookingCancelled::class,
                fn(BookingCancelled $event) => $event->booking->id === $booking->id
                    && $event->booking->status === BookingStatus::Cancelled
            );

            $this->assertDatabaseHas('bookings', [
                'id' => $booking->id,
                'status' => BookingStatus::Cancelled->value,
            ]);
        }

        $this->assertDatabaseHas('bookings', [
            'id' => $alreadyCancelled->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
    }

    public function test_event_cancellation_does_not_affect_other_event_bookings(): void
    {
        $eventA = Event::factory()
            ->published()
            ->create(['capacity' => 10]);

        $eventB = Event::factory()
            ->published()
            ->create(['capacity' => 10]);

        $ticketA = TicketType::factory()
            ->for($eventA)
            ->create(['quantity' => 10]);

        $ticketB = TicketType::factory()
            ->for($eventB)
            ->create(['quantity' => 10]);

        $bookingA = Booking::factory()
            ->create([
                'ticket_type_id' => $ticketA->id,
                'status' => BookingStatus::Confirmed,
            ]);

        $bookingB = Booking::factory()
            ->create([
                'ticket_type_id' => $ticketB->id,
                'status' => BookingStatus::Confirmed,
            ]);

        EventFacade::fake([BookingCancelled::class]);
        app(EventCancellationService::class)->cancel($eventA);

        EventFacade::assertDispatchedTimes(
            BookingCancelled::class,
            1
        );

        $this->assertDatabaseHas('bookings', [
            'id' => $bookingA->id,
            'status' => BookingStatus::Cancelled->value,
        ]);

        $this->assertDatabaseHas('bookings', [
            'id' => $bookingB->id,
            'status' => BookingStatus::Confirmed->value,
        ]);

        $this->assertDatabaseHas('events', [
            'id' => $eventA->id,
            'status' => EventStatus::Cancelled->value,
        ]);

        $this->assertDatabaseHas('events', [
            'id' => $eventB->id,
            'status' => EventStatus::Published->value,
        ]);

        EventFacade::assertDispatched(
            BookingCancelled::class,
            fn(BookingCancelled $event) => $event->booking->id === $bookingA->id
        );
    }
}
