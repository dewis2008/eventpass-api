<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BookingController extends Controller
{
    public function store(StoreBookingRequest $request, BookingService $bookingService, TicketType $ticketType): JsonResponse
    {
        $data = $request->validated();

        $booking = $bookingService->create(
            $ticketType,
            $request->user(),
            $data
        );

        return response()->json(['booking' => new BookingResource($booking)], 201);
    }

    public function cancel(Booking $booking): JsonResponse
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

            Gate::authorize('cancel', $lockedBooking);

            if ($lockedBooking->status !== 'confirmed') {
                abort(409, 'Booking is already cancelled.');
            }

            $lockedBooking->status = 'cancelled';
            $lockedBooking->save();

            return response()->json(['booking' => $lockedBooking], 200);
        }, 3);
    }

    public function show(Booking $booking): JsonResponse
    {

        Gate::authorize('view', $booking);

        return response()->json(['booking' => new BookingResource($booking)])
            ->setStatusCode(200);
    }
}
