<?php

namespace Tests\Feature\Services;

use App\Enums\BookingStatus;
use App\Events\BookingCancelled;
use App\Exceptions\BookingAlreadyCancelledException;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingCancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventFacade;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingCancellationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_can_cancel_booking(): void
    {
        $booking = Booking::factory()
            ->create([
                'status' => BookingStatus::Confirmed,
            ]);

        $service = app(BookingCancellationService::class);
        $cancelledBooking = $service->cancel($booking);

        $this->assertSame($cancelledBooking->id, $booking->id);
        $this->assertSame(BookingStatus::Cancelled, $cancelledBooking->status);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
    }

    public function test_service_reject_already_cancelled_booking(): void
    {
        $booking = Booking::factory()
            ->create([
                'status' => BookingStatus::Cancelled,
            ]);

        $this->expectException(BookingAlreadyCancelledException::class);
        app(BookingCancellationService::class)->cancel($booking);
    }

    public function test_booking_cancelled_event_is_dispatched_only_once(): void
    {
        $user = User::factory()
            ->create();

        $booking = Booking::factory()
            ->create([
                'user_id' => $user->id,
                'status' => BookingStatus::Confirmed,
            ]);

        Sanctum::actingAs($user);

        EventFacade::fake([BookingCancelled::class]);

        $url = "/api/bookings/{$booking->id}/cancel";

        $first = $this->patchJson($url);
        $second = $this->patchJson($url);

        $first->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Cancelled->value);

        $second->assertConflict();

        EventFacade::assertDispatchedTimes(
            BookingCancelled::class,
            1
        );

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
    }
}
