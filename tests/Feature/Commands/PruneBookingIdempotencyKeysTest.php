<?php

namespace Tests\Feature\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingIdempotencyKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PruneBookingIdempotencyKeysTest extends TestCase
{
    use RefreshDatabase;

    public function test_completed_key_older_than_24_hours_is_deleted(): void
    {
        $user = User::factory()
            ->create();

        $booking = Booking::factory()
            ->create([
                'user_id' => $user->id,
                'status' => BookingStatus::Confirmed,
            ]);

        $keyRecord = BookingIdempotencyKey::query()
            ->create([
                'user_id' => $user->id,
                'key' => 'old-key-123',
                'request_hash' => hash('sha256', 'test-request'),
                'booking_id' => $booking->id,
            ]);

        DB::table('booking_idempotency_keys')
            ->where('id', $keyRecord->id)
            ->update([
                'updated_at' => now()->subHours(25),
            ]);

        $this->artisan('idempotency:prune')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('booking_idempotency_keys', [
            'id' => $keyRecord->id,
        ]);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'user_id' => $user->id,
            'status' => BookingStatus::Confirmed->value,
        ]);

    }

    public function test_completed_key_younger_than_24_hours_is_kept(): void
    {
        $user = User::factory()
            ->create();

        $booking = Booking::factory()
            ->create([
                'user_id' => $user->id,
                'status' => BookingStatus::Confirmed,
            ]);

        $keyRecord = BookingIdempotencyKey::query()
            ->create([
                'user_id' => $user->id,
                'key' => 'old-key-123',
                'request_hash' => hash('sha256', 'test-request'),
                'booking_id' => $booking->id,
            ]);

        DB::table('booking_idempotency_keys')
            ->where('id', $keyRecord->id)
            ->update([
                'updated_at' => now()->subHours(23),
            ]);

        $this->artisan('idempotency:prune')
            ->assertExitCode(0);

        $this->assertDatabaseHas('booking_idempotency_keys', [
            'id' => $keyRecord->id,
            'user_id' => $user->id,
            'key' => 'old-key-123',
            'booking_id' => $booking->id,
        ]);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'user_id' => $user->id,
            'status' => BookingStatus::Confirmed->value,
        ]);

    }

    public function test_old_key_with_booking_id_is_null_kept(): void
    {
        $user = User::factory()
            ->create();

        $keyRecord = BookingIdempotencyKey::query()
            ->create([
                'user_id' => $user->id,
                'key' => 'old-key-123',
                'request_hash' => hash('sha256', 'test-request'),
                'booking_id' => null,
            ]);

        DB::table('booking_idempotency_keys')
            ->where('id', $keyRecord->id)
            ->update([
                'updated_at' => now()->subHours(25),
            ]);

        $this->artisan('idempotency:prune')
            ->assertExitCode(0);

        $this->assertDatabaseHas('booking_idempotency_keys', [
            'id' => $keyRecord->id,
            'user_id' => $user->id,
            'key' => 'old-key-123',
            'booking_id' => null,
        ]);
    }
}
