<?php

namespace Tests\Feature\Api;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketTypeResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_ticket_type_returns_ticket_type_resource(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'capacity' => 100,
            ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/events/{$event->id}/ticket-types", [
            'event_id' => $event->id,
            'name' => 'Test Ticket Type',
            'quantity' => 20,
            'price_cents' => 5000,
        ]);
        $response->assertCreated();

        $response->assertJsonPath('ticketType.event_id', $event->id)
            ->assertJsonPath('ticketType.quantity', 20)
            ->assertJsonPath('ticketType.price_cents', 5000);

        $response->assertJsonMissingPath('ticketType.created_at')
            ->assertJsonMissingPath('ticketType.updated_at');

    }
}
