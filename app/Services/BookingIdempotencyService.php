<?php

namespace App\Services;

use App\Exceptions\IdempotencyKeyConflictException;
use App\Models\Booking;
use App\Models\BookingIdempotencyKey;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BookingIdempotencyService
{
    public function __construct(
        private readonly BookingService $bookingService
    ) {
    }

    public function create(
        TicketType $ticketType,
        User $user,
        array $data,
        string $key
    ): Booking {
        ksort($data);

        $requestHash = hash('sha256', json_encode([
            'ticket_type_id' => $ticketType->id,
            'data' => $data,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use (
            $ticketType,
            $user,
            $data,
            $key,
            $requestHash
        ) {
            $keyRecord = BookingIdempotencyKey::query()
                ->createOrFirst(
                    [
                        'user_id' => $user->id,
                        'key' => $key,
                    ],
                    [
                        'request_hash' => $requestHash,
                    ]
                );

            $lockedKey = BookingIdempotencyKey::query()
                ->lockForUpdate()
                ->findOrFail($keyRecord->id);

            if (!hash_equals(
                $lockedKey->request_hash,
                $requestHash
            )) {
                throw new IdempotencyKeyConflictException;
            }

            if ($lockedKey->booking_id !== null) {
                return Booking::query()
                    ->findOrFail($lockedKey->booking_id);
            }

            $booking = $this->bookingService->create(
                $ticketType,
                $user,
                $data
            );

            $lockedKey->booking_id = $booking->id;
            $lockedKey->save();

            return $booking;
        }, 3);
    }
}
