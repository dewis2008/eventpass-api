<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\TicketType;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use App\Models\Event;

class BookingController extends Controller
{
    public function store(StoreBookingRequest $request, TicketType $ticketType): JsonResponse
    {
        $data = $request->validated();

        return DB::transaction(function () use ($request, $data, $ticketType) {
            $lockedEvent = Event::query()->lockForUpdate()->findOrFail($ticketType->event_id);
            $lockedTicketType = TicketType::query()->lockForUpdate()->findOrFail($ticketType->id);

            if($lockedEvent->status !== EventStatus::Published) {
                abort(409, 'Event is not available for booking.');
            }


            $reserved = $lockedTicketType->bookings()->where('status', 'confirmed')->sum('quantity');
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

            $booking = $lockedTicketType->bookings()->create($bookingData);
            $booking->status = 'confirmed';
            $booking->user()->associate($request->user());
            $booking->save();

            return response()->json(['booking' => $booking], 201);

        }, 3);
    }

    public function cancel(Booking $booking): JsonResponse
    {

        return DB::transaction(function () use ($booking) {

            $ticketType = TicketType::query()->findOrFail($booking->ticket_type_id);

            Event::query()->lockForUpdate()->findOrFail($ticketType->event_id);

            TicketType::query()->lockForUpdate()->findOrFail($ticketType->id);

            $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            Gate::authorize('cancel', $lockedBooking);

            if ($lockedBooking->status !== 'confirmed') {
                abort(409, 'Booking is already cancelled.');
            }

            $lockedBooking->status = 'cancelled';
            $lockedBooking->save();

            return response()->json(['booking' => $lockedBooking], 200);
        }, 3);
    }
}
