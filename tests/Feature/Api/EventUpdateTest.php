<?php

namespace Tests\Feature\Api;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_cannot_reduce_capacity_below_allocated_tickets(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create(
                [
                    'user_id' => $owner->id,
                    'capacity' => 100,
                ]
            );

        TicketType::factory()
            ->create(
                [
                    'event_id' => $event->id,
                    'quantity' => 40,
                ]
            );
        TicketType::factory()
            ->create(
                [
                    'event_id' => $event->id,
                    'quantity' => 50,
                ]
            );

        Sanctum::actingAs($owner);
        $response = $this->patchJson("/api/events/{$event->id}", [
            'capacity' => 70,
        ]);
        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'capacity' => 100,
        ]);
    }

    public function test_owner_can_reduce_capacity_to_exactly_allocated_tickets(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'capacity' => 100,
            ]);

        TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'name' => 'VIP',
                'quantity' => 40,
            ]);

        TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'name' => 'standard',
                'quantity' => 50,
            ]);

        Sanctum::actingAs($owner);
        $response = $this->patchJson("/api/events/{$event->id}", [
            'capacity' => 90,
        ]);
        $response->assertOk();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'capacity' => 90,
        ]);
    }

    public function test_owner_can_increase_event_capacity(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'capacity' => 100,
            ]);
        TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'name' => 'VIP',
                'quantity' => 40,
            ]);
        TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'name' => 'standard',
                'quantity' => 50,
            ]);
        Sanctum::actingAs($owner);
        $response = $this->patchJson("/api/events/{$event->id}", [
            'capacity' => 110,
        ]);
        $response->assertOk();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'capacity' => 110,
        ]);
    }

    public function test_owner_cannot_change_event_status_or_owner_via_update(): void
    {
        $owner = User::factory()
            ->create();
        $otherUser = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Draft,
            ]);

        Sanctum::actingAs($owner);
        $response = $this->patchJson("/api/events/{$event->id}", [
            'status' => EventStatus::Published->value,
            'user_id' => $otherUser->id,
        ]);
        $response->assertOk();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Draft->value,
        ]);
    }

    public function test_other_user_cannot_update_event(): void
    {
        $owner = User::factory()
            ->create();
        $otherUser = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'title' => 'Original title',
                'status' => EventStatus::Draft,
            ]);
        Sanctum::actingAs($otherUser);
        $response = $this->patchJson("/api/events/{$event->id}", [
            'title' => 'Changed title',
            'status' => EventStatus::Published->value,
        ]);
        $response->assertForbidden();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => 'Original title',
            'status' => EventStatus::Draft->value,
        ]);
    }
}
