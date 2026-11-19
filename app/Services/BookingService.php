<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Events\BookingCreated;
use App\Exceptions\EventNotAvailableForBookingException;
use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function create(TicketType $ticketType, User $user, array $data): Booking
    {
        return DB::transaction(function () use ($user, $data, $ticketType) {
            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($ticketType->event_id);
            $lockedTicketType = TicketType::query()
                ->lockForUpdate()
                ->findOrFail($ticketType->id);

            if ($lockedEvent->status !== EventStatus::Published) {
                throw new EventNotAvailableForBookingException;
            }

            $reserved = $lockedTicketType->bookings()
                ->where('status', BookingStatus::Confirmed)
                ->sum('quantity');
            $available = $lockedTicketType->quantity - $reserved;

            if ($data['quantity'] > $available) {
                throw ValidationException::withMessages([
                    'quantity' => ['Not enough tickets available.'],
                ]);
            }

            $bookingData = [
                ...$data,
                'unit_price_cents' => $lockedTicketType->price_cents,
            ];

            $booking = $lockedTicketType->bookings()
                ->create($bookingData);
            $booking->status = BookingStatus::Confirmed;
            $booking->user()
                ->associate($user);
            $booking->save();

            BookingCreated::dispatch($booking);

            return $booking;

        }, 3);
    }
}
