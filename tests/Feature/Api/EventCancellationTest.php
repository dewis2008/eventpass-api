<?php

namespace Tests\Feature\Api;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventCancellationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_cancel_published_event(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Published,
            ]);
        Sanctum::actingAs($owner);
        $response = $this->patchJson("api/events/{$event->id}/cancel");
        $response->assertStatus(200);
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Cancelled->value,
        ]);
    }

    public function test_owner_cannot_cancel_event_twice(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Published,
            ]);
        Sanctum::actingAs($owner);
        $firstResponse = $this->patchJson("api/events/{$event->id}/cancel");
        $firstResponse->assertOk();
        $secondResponse = $this->patchJson("api/events/{$event->id}/cancel");
        $secondResponse->assertConflict()
            ->assertJsonPath(
                'message',
                'Event already cancelled.'
            );
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Cancelled->value,
        ]);

    }

    public function test_other_user_cannot_cancel_other_user_event(): void
    {
        $owner = User::factory()
            ->create();
        $otherUser = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Published,
            ]);
        Sanctum::actingAs($otherUser);
        $response = $this->patchJson("api/events/{$event->id}/cancel");
        $response->assertForbidden();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Published->value,
        ]);
    }

    public function test_guest_cannot_cancel_event(): void
    {
        $event = Event::factory()
            ->create([
                'status' => EventStatus::Published,
            ]);
        $response = $this->patchJson("api/events/{$event->id}/cancel");
        $response->assertUnauthorized();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Published->value,
        ]);
    }

    public function test_cancelling_event_cancels_all_confirmed_bookings(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Published,
            ]);
        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
            ]);
        $firstBooking = Booking::factory()
            ->create([
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);
        $secondBooking = Booking::factory()
            ->create([
                'ticket_type_id' => $ticketType->id,
                'status' => BookingStatus::Confirmed,
            ]);
        Sanctum::actingAs($owner);
        $response = $this->patchJson("api/events/{$event->id}/cancel");
        $response->assertOk();
        $this->assertDatabaseHas('bookings', [
            'id' => $firstBooking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $secondBooking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Cancelled->value,
        ]);
    }

    public function test_cancelling_event_only_affects_its_confirmed_bookings(): void
    {
        $owner = User::factory()
            ->create();
        $firstEvent = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Published,
            ]);
        $firstTicketType = TicketType::factory()
            ->create([
                'event_id' => $firstEvent->id,
                'name' => 'VIP',
            ]);
        $secondTicketType = TicketType::factory()
            ->create([
                'event_id' => $firstEvent->id,
                'name' => 'Standard',
            ]);
        $secondEvent = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Published,
            ]);
        $thirdTicketType = TicketType::factory()
            ->create([
                'event_id' => $secondEvent->id,
                'name' => 'Standard',
            ]);
        $firstBooking = Booking::factory()
            ->create([
                'ticket_type_id' => $firstTicketType->id,
                'status' => BookingStatus::Confirmed,
            ]);
        $secondBooking = Booking::factory()
            ->create([
                'ticket_type_id' => $firstTicketType->id,
                'status' => BookingStatus::Cancelled,
                'updated_at' => '2020-01-01 00:00:00',
            ]);
        $thirdBooking = Booking::factory()
            ->create([
                'ticket_type_id' => $secondTicketType->id,
                'status' => BookingStatus::Confirmed,
            ]);
        $fourthBooking = Booking::factory()
            ->create([
                'ticket_type_id' => $thirdTicketType->id,
                'status' => BookingStatus::Confirmed,
            ]);

        Sanctum::actingAs($owner);
        $this->patchJson("api/events/{$firstEvent->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('events', [
            'id' => $firstEvent->id,
            'status' => EventStatus::Cancelled->value,
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $firstBooking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $secondBooking->id,
            'status' => BookingStatus::Cancelled->value,
            'updated_at' => '2020-01-01 00:00:00',
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $thirdBooking->id,
            'status' => BookingStatus::Cancelled->value,
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $fourthBooking->id,
            'status' => BookingStatus::Confirmed->value,
        ]);
        $this->assertDatabaseHas('events', [
            'id' => $secondEvent->id,
            'status' => EventStatus::Published->value,
        ]);
    }
}
