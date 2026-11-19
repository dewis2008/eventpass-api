<?php

namespace App\Listeners;

use App\Enums\BookingStatus;
use App\Events\BookingCreated;
use App\Mail\BookingConfirmationMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Mail;

class SendBookingConfirmation implements ShouldQueueAfterCommit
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
    public function handle(BookingCreated $event): void
    {
        $booking = $event->booking->fresh();

        if ($booking === null || $booking->status !== BookingStatus::Confirmed) {
            return;
        }

        Mail::to($booking->customer_email)
            ->send(new BookingConfirmationMail($booking));
    }
}
