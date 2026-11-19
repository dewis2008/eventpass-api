<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Events\BookingCancelled;
use App\Exceptions\BookingAlreadyCancelledException;
use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Support\Facades\DB;

class BookingCancellationService
{
    public function cancel(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking) {

            $ticketType = TicketType::query()
                ->findOrFail($booking->ticket_type_id);

            Event::query()
                ->lockForUpdate()
                ->findOrFail($ticketType->event_id);

            TicketType::query()
                ->lockForUpdate()
                ->findOrFail($ticketType->id);

            $lockedBooking = Booking::query()
                ->lockForUpdate()
                ->findOrFail($booking->id);

            if ($lockedBooking->status !== BookingStatus::Confirmed) {
                throw new BookingAlreadyCancelledException;
            }

            $lockedBooking->status = BookingStatus::Cancelled;
            $lockedBooking->save();

            BookingCancelled::dispatch($lockedBooking);

            return $lockedBooking;
        }, 3);
    }
}
