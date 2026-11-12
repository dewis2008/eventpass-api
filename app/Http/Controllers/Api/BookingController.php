<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\TicketType;
use App\Services\BookingCancellationService;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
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

    public function cancel(Booking $booking, BookingCancellationService $bookingCancellationService): JsonResponse
    {
        Gate::authorize('cancel', $booking);

        $cancelledBooking = $bookingCancellationService->cancel($booking);

        return response()->json(['booking' => new BookingResource($cancelledBooking)], 200);
    }

    public function show(Booking $booking): JsonResponse
    {

        Gate::authorize('view', $booking);

        return response()->json(['booking' => new BookingResource($booking)])
            ->setStatusCode(200);
    }
}
