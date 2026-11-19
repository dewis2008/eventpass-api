<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Events\BookingCancelled;
use App\Exceptions\EventAlreadyCancelledException;
use App\Models\Booking;
use App\Models\Event;
use Illuminate\Support\Facades\DB;

class EventCancellationService
{
    public function cancel(Event $event): Event
    {
        return DB::transaction(function () use ($event) {
            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            if ($lockedEvent->status === EventStatus::Cancelled) {
                throw new EventAlreadyCancelledException;
            }

            $lockedEvent->status = EventStatus::Cancelled;
            $lockedEvent->save();

            $bookings = Booking::query()
                ->whereHas('ticketType', function ($query) use ($lockedEvent) {
                    $query->where('event_id', $lockedEvent->id);
                })
                ->where('status', BookingStatus::Confirmed)
                ->lockForUpdate()
                ->get();

            Booking::query()
                ->whereKey($bookings->modelKeys())
                ->update(['status' => BookingStatus::Cancelled]);

            foreach ($bookings as $booking) {
                $booking->status = BookingStatus::Cancelled;

                BookingCancelled::dispatch($booking);
            }

            return $lockedEvent;
        }, 3);
    }
}
