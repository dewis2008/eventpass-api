<?php

namespace Tests\Feature\Listeners;

use App\Enums\BookingStatus;
use App\Events\BookingCreated;
use App\Listeners\SendBookingConfirmation;
use App\Mail\BookingConfirmationMail;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendBookingConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_listener_sends_booking_confirmation_email(): void
    {
        $user = User::factory()
            ->create();

        $booking = Booking::factory()
            ->create([
                'user_id' => $user->id,
                'customer_email' => $user->email,
                'quantity' => 2,
                'unit_price_cents' => 8000,
                'status' => BookingStatus::Confirmed,
            ]);

        Mail::fake();

        $listener = app(SendBookingConfirmation::class);

        $listener->handle(
            new BookingCreated($booking)
        );

        Mail::assertSent(
            BookingConfirmationMail::class,
            function (BookingConfirmationMail $mail) use ($user, $booking) {
                return $mail->hasTo($user->email)
                    && $mail->booking->is($booking);
            }
        );

        Mail::assertSentCount(1);
    }

    public function test_booking_confirmation_mail_contains_correct_booking_details(): void
    {
        $booking = Booking::factory()
            ->create([
                'quantity' => 2,
                'unit_price_cents' => 8000,
                'status' => BookingStatus::Confirmed,
            ]);

        $mail = new BookingConfirmationMail($booking);

        $mail->assertHasSubject('EventPass - Booking Confirmation');

        $mail->assertSeeInHtml('Booking ID: '.$booking->id);
        $mail->assertSeeInHtml('Quantity: 2');
        $mail->assertSeeInHtml('Price per ticket: 80.00 EUR');
        $mail->assertSeeInHtml('Status: '.BookingStatus::Confirmed->value);
    }

    public function test_listener_does_not_send_confirmation_for_cancelled_booking(): void
    {
        $booking = Booking::factory()
            ->create([
                'status' => BookingStatus::Confirmed,
            ]);

        $event = new BookingCreated($booking);

        DB::table('bookings')
            ->where('id', $booking->id)
            ->update([
                'status' => BookingStatus::Cancelled->value,
            ]);

        Mail::fake();

        $listener = app(SendBookingConfirmation::class);

        $listener->handle($event);

        Mail::assertNothingSent();
    }
}
