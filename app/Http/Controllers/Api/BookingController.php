<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\TicketType;
use App\Services\BookingCancellationService;
use App\Services\BookingIdempotencyService;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function store(
        StoreBookingRequest $request,
        BookingService $bookingService,
        BookingIdempotencyService $idempotencyService,
        TicketType $ticketType
    ): JsonResponse {
        $data = $request->validated();
        $key = $request->header('Idempotency-Key');

        if ($key !== null &&
            !preg_match('/\A[A-Za-z0-9._:-]{1,128}\z/', $key)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Invalid Idempotency-Key.',
            ]);
        }

        if ($key === null) {
            $booking = $bookingService->create(
                $ticketType,
                $request->user(),
                $data
            );
        } else {
            $booking = $idempotencyService->create(
                $ticketType,
                $request->user(),
                $data,
                $key
            );
        }

        return response()->json([
            'booking' => new BookingResource($booking),
        ], 201);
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

        return response()
            ->json(['booking' => new BookingResource($booking)])
            ->setStatusCode(200);
    }
}
