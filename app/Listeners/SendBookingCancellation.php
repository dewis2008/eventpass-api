<?php

namespace App\Listeners;

use App\Enums\BookingStatus;
use App\Events\BookingCancelled;
use App\Mail\BookingCancellationMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Mail;

class SendBookingCancellation implements ShouldQueueAfterCommit
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(BookingCancelled $event): void
    {
        $booking = $event->booking->fresh();

        if ($booking === null || $booking->status !== BookingStatus::Cancelled) {
            return;
        }

        Mail::to($booking->customer_email)
            ->send(new BookingCancellationMail($booking));
    }
}
