<?php

namespace Tests\Feature\Listeners;

use App\Enums\BookingStatus;
use App\Events\BookingCancelled;
use App\Listeners\SendBookingCancellation;
use App\Mail\BookingCancellationMail;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendBookingCancellationTest extends TestCase
{
    use RefreshDatabase;

    public function test_listener_sends_cancellation_email(): void
    {
        $user = User::factory()
            ->create();

        $booking = Booking::factory()
            ->create([
                'user_id' => $user->id,
                'customer_email' => $user->email,
                'quantity' => 2,
                'unit_price_cents' => 8000,
                'status' => BookingStatus::Cancelled,
            ]);

        Mail::fake();

        $listener = app(SendBookingCancellation::class);
        $listener->handle(new BookingCancelled($booking));

        Mail::assertSent(
            BookingCancellationMail::class,
            function (BookingCancellationMail $mail) use ($user, $booking) {
                $mail->assertSeeInHtml('Status: '.BookingStatus::Cancelled->value);

                return $mail->hasTo($user->email)
                    && $mail->booking->is($booking);
            }
        );
    }
}
