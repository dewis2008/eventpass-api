<?php

namespace Tests\Feature\Api;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Events\BookingCreated;
use App\Models\BookingIdempotencyKey;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_request_with_same_key_creates_only_one_booking(): void
    {
        $user = User::factory()
            ->create();

        $ticketType = $this->createPublishedTicketType();

        Sanctum::actingAs($user);

        $url = "/api/ticket-types/{$ticketType->id}/bookings";

        $data = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $headers = [
            'Idempotency-Key' => 'test-booking-123',
        ];

        $first = $this->postJson($url, $data, $headers);
        $second = $this->postJson($url, $data, $headers);

        $first->assertCreated();
        $second->assertCreated();

        $firstBookingId = $first->json('booking.id');
        $secondBookingId = $second->json('booking.id');

        $this->assertNotNull($firstBookingId);
        $this->assertSame($firstBookingId, $secondBookingId);

        $this->assertDatabaseCount('bookings', 1);
    }

    private function createPublishedTicketType(
        int $capacity = 10,
        int $quantity = 10,
    ): TicketType {
        return TicketType::factory()
            ->for(
                Event::factory()
                    ->published()
                    ->state([
                        'capacity' => $capacity,
                    ])
            )
            ->create([
                'quantity' => $quantity,
                'price_cents' => 8000,
            ]);
    }

    public function test_same_key_with_different_payload_returns_conflict(): void
    {
        $user = User::factory()
            ->create();

        $ticketType = $this->createPublishedTicketType();

        Sanctum::actingAs($user);

        $url = "/api/ticket-types/{$ticketType->id}/bookings";

        $headers = [
            'Idempotency-Key' => 'test-booking-123',
        ];

        $firstData = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $secondData = [
            'customer_email' => $user->email,
            'quantity' => 3,
        ];

        $first = $this->postJson($url, $firstData, $headers);
        $second = $this->postJson($url, $secondData, $headers);

        $first->assertCreated();
        $second->assertConflict();

        $firstBookingId = $first->json('booking.id');

        $this->assertNotNull($firstBookingId);

        $this->assertDatabaseCount('bookings', 1);

        $this->assertDatabaseHas('bookings', [
            'id' => $firstBookingId,
            'user_id' => $user->id,
            'ticket_type_id' => $ticketType->id,
            'quantity' => 2,
            'status' => BookingStatus::Confirmed->value,
        ]);
    }

    public function test_same_key_can_create_new_booking_after_expired_key_is_pruned(): void
    {
        $user = User::factory()
            ->create();

        $ticketType = $this->createPublishedTicketType();

        Sanctum::actingAs($user);

        $url = "/api/ticket-types/{$ticketType->id}/bookings";
        $data = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $headers = [
            'Idempotency-Key' => 'test-expired-123',
        ];

        $first = $this->postJson($url, $data, $headers);

        $first->assertCreated();

        $firstBookingId = $first->json('booking.id');
        $this->assertNotNull($firstBookingId);

        $keyRecord = BookingIdempotencyKey::query()
            ->where('user_id', $user->id)
            ->where('key', 'test-expired-123')
            ->firstOrFail();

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

        $second = $this->postJson($url, $data, $headers);

        $second->assertCreated();

        $secondBookingId = $second->json('booking.id');

        $this->assertNotNull($secondBookingId);

        $this->assertNotSame($firstBookingId, $secondBookingId);

        $this->assertDatabaseCount('bookings', 2);

        $this->assertDatabaseCount('booking_idempotency_keys', 1);

        $this->assertDatabaseHas('booking_idempotency_keys', [
            'user_id' => $user->id,
            'key' => 'test-expired-123',
            'booking_id' => $second->json('booking.id'),
        ]);

    }

    public function test_repeated_booking_request_after_cancellation(): void
    {
        $user = User::factory()
            ->create();

        $ticketType = $this->createPublishedTicketType();

        Sanctum::actingAs($user);

        $url = "/api/ticket-types/{$ticketType->id}/bookings";

        $data = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $headers = [
            'Idempotency-Key' => 'test-after-cancellation-123',
        ];

        $first = $this->postJson($url, $data, $headers);

        $first->assertCreated()
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value);

        $firstBookingId = $first->json('booking.id');

        $this->assertNotNull($firstBookingId);

        $this->patchJson("/api/bookings/{$firstBookingId}/cancel")
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Cancelled->value);

        $this->assertDatabaseHas('bookings', [
            'id' => $firstBookingId,
            'user_id' => $user->id,
            'status' => BookingStatus::Cancelled->value,
        ]);

        $second = $this->postJson($url, $data, $headers);

        $second->assertCreated()
            ->assertJsonPath('booking.id', $firstBookingId)
            ->assertJsonPath('booking.status', BookingStatus::Cancelled->value);

        $this->assertDatabaseCount('bookings', 1);

        $this->assertDatabaseCount('booking_idempotency_keys', 1);

        $this->assertDatabaseHas('booking_idempotency_keys', [
            'user_id' => $user->id,
            'key' => 'test-after-cancellation-123',
            'booking_id' => $firstBookingId,
        ]);
    }

    public function test_different_users_can_use_same_idempotency_key(): void
    {
        $userA = User::factory()
            ->create();

        $userB = User::factory()
            ->create();

        $ticketType = $this->createPublishedTicketType();

        Sanctum::actingAs($userA);

        $url = "/api/ticket-types/{$ticketType->id}/bookings";

        $dataA = [
            'customer_email' => $userA->email,
            'quantity' => 2,
        ];

        $dataB = [
            'customer_email' => $userA->email,
            'quantity' => 2,
        ];

        $headers = [
            'Idempotency-Key' => 'shared-key-123',
        ];

        $first = $this->postJson($url, $dataA, $headers);

        $first->assertCreated();

        Sanctum::actingAs($userB);

        $second = $this->postJson($url, $dataB, $headers);

        $second->assertCreated();

        $this->assertNotSame($first->json('booking.id'), $second->json('booking.id'));

        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseCount('booking_idempotency_keys', 2);

        $firstBookingId = $first->json('booking.id');
        $secondBookingId = $second->json('booking.id');

        $this->assertDatabaseHas('booking_idempotency_keys', [
            'user_id' => $userA->id,
            'key' => 'shared-key-123',
            'booking_id' => $firstBookingId,
        ]);

        $this->assertDatabaseHas('booking_idempotency_keys', [
            'user_id' => $userB->id,
            'key' => 'shared-key-123',
            'booking_id' => $secondBookingId,
        ]);
    }

    public function test_same_user_cannot_reuse_key_for_different_ticket_type(): void
    {
        $user = User::factory()
            ->create();

        $event = Event::factory()
            ->create([
                'status' => EventStatus::Published,
                'capacity' => 20,
            ]);

        $vip = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 10,
                'name' => 'VIP',
            ]);

        $standard = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 10,
                'name' => 'Standard',
            ]);

        Sanctum::actingAs($user);

        $headers = [
            'Idempotency-Key' => 'shared-key-123',
        ];

        $data = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $first = $this->postJson(
            "/api/ticket-types/{$vip->id}/bookings",
            $data,
            $headers
        );

        $second = $this->postJson(
            "/api/ticket-types/{$standard->id}/bookings",
            $data,
            $headers
        );

        $first->assertCreated();

        $second->assertConflict()
            ->assertJsonMissingPath('booking.id');

        $firstBookingId = $first->json('booking.id');

        $this->assertNotNull($firstBookingId);

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('booking_idempotency_keys', 1);

        $this->assertDatabaseHas('bookings', [
            'id' => $firstBookingId,
            'user_id' => $user->id,
            'ticket_type_id' => $vip->id,
            'customer_email' => $user->email,
            'quantity' => 2,
            'status' => BookingStatus::Confirmed->value,
        ]);

        $this->assertDatabaseHas('booking_idempotency_keys', [
            'user_id' => $user->id,
            'key' => 'shared-key-123',
            'booking_id' => $firstBookingId,
        ]);
    }

    public function test_repeated_request_dispatches_booking_created_event_only_once(): void
    {
        $user = User::factory()
            ->create();

        $ticketType = $this->createPublishedTicketType();

        Sanctum::actingAs($user);

        $url = "/api/ticket-types/{$ticketType->id}/bookings";

        $data = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $headers = [
            'Idempotency-Key' => 'test-after-cancellation-123',
        ];

        EventFacade::fake([BookingCreated::class]);

        $first = $this->postJson($url, $data, $headers);

        $second = $this->postJson($url, $data, $headers);

        $first->assertCreated();

        $second->assertCreated();

        EventFacade::assertDispatchedTimes(BookingCreated::class, 1);
    }
}
