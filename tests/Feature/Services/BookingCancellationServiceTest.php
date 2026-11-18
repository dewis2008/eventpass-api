<?php

namespace Tests\Feature\Services;

use App\Exceptions\BookingAlreadyCancelledException;
use App\Models\Booking;
use App\Services\BookingCancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingCancellationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_can_cancel_booking(): void
    {
        $booking = Booking::factory()
            ->create([
                'status' => 'confirmed',
            ]);

        $service = app(BookingCancellationService::class);
        $cancelledBooking = $service->cancel($booking);

        $this->assertSame($cancelledBooking->id, $booking->id);
        $this->assertSame('cancelled', $cancelledBooking->status);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_service_reject_already_cancelled_booking(): void
    {
        $booking = Booking::factory()
            ->create([
                'status' => 'cancelled',
            ]);

        $this->expectException(BookingAlreadyCancelledException::class);
        app(BookingCancellationService::class)->cancel($booking);
    }
}
