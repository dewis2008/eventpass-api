<?php

namespace Tests\Feature\Api;

use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketTypeAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_create_tickets_for_another_users_event(): void
    {
        $owner = User::factory()
            ->create();
        $otherUser = User::factory()
            ->create();

        $event = Event::factory()
            ->create(
                [
                    'user_id' => $owner->id,
                ]
            );

        Sanctum::actingAs($otherUser);

        $response = $this->postJson(
            "/api/events/{$event->id}/ticket-types",
            [
                'name' => 'VIP',
                'price_cents' => 8000,
                'quantity' => 10,
            ]
        );

        $response->assertForbidden();

        $this->assertDatabaseCount('ticket_types', 0);
    }

    public function test_event_owner_can_create_ticket_type(): void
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
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/events/{$event->id}/ticket-types", [
            'name' => 'VIP',
            'price_cents' => 8000,
            'quantity' => 10,
        ]);
        $response->assertCreated();
        $this->assertDatabaseHas('ticket_types', [
            'event_id' => $event->id,
            'name' => 'VIP',
            'price_cents' => 8000,
            'quantity' => 10,
        ]);
        $this->assertDatabaseCount('ticket_types', 1);
    }

    public function test_guest_cannot_create_ticket_type(): void
    {
        $event = Event::factory()
            ->create();

        $response = $this->postJson("/api/events/{$event->id}/ticket-types", [
            'name' => 'VIP',
            'price_cents' => 8000,
            'quantity' => 10,
        ]);
        $response->assertUnauthorized();
        $this->assertDatabaseCount('ticket_types', 0);
    }

    public function test_cannot_create_ticket_type_when_event_exceeded(): void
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

        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 80,
            ]);

        Sanctum::actingAs($owner);
        $response = $this->postJson("/api/events/{$event->id}/ticket-types", [
            'name' => 'VIP',
            'price_cents' => 8000,
            'quantity' => 30,
        ]);
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('quantity');

        $this->assertDatabaseCount('ticket_types', 1);

        $this->assertDatabaseHas('ticket_types', [
            'id' => $ticketType->id,
            'event_id' => $event->id,
            'quantity' => 80,
        ]);
    }
}
