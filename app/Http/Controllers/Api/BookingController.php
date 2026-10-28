<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\TicketType;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function store(StoreBookingRequest $request, TicketType $ticketType): JsonResponse
    {
        $data = $request->validated();

        return DB::transaction(function () use ($request, $data, $ticketType) {
            $lockedTicketType = TicketType::query()->lockForUpdate()->findOrFail($ticketType->id);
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

        }
        );
    }

    public function cancel(Booking $booking): JsonResponse
    {

        return DB::transaction(function () use ($booking) {
            TicketType::query()->lockForUpdate()->findOrFail($booking->ticket_type_id);
            $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            Gate::authorize('cancel', $lockedBooking);

            if ($lockedBooking->status !== 'confirmed') {
                abort(409, 'Booking is already cancelled.');
            }

            $lockedBooking->status = 'cancelled';
            $lockedBooking->save();

            return response()->json(['booking' => $lockedBooking], 200);
        });
    }
}
