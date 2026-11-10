<?php

namespace Tests\Feature\Api;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_event_returns_only_allowed_fields(): void
    {
        $event = Event::factory()
            ->create([
                'title' => 'Test Event',
                'capacity' => 100,
            ]);

        $response = $this->getJson("/api/events/{$event->id}");
        $response->assertOk();

        $response->assertJsonPath('event.title', 'Test Event')
            ->assertJsonPath('event.capacity', 100);

        $response->assertJsonMissingPaths(['event.user_id', 'event.created_at']);

        $response->assertJsonStructure([
            'event' => [
                'id',
                'title',
                'description',
                'starts_at',
                'capacity',
                'status',
            ],
        ]);
    }

    public function test_index_returns_events_using_resource(): void
    {
        Event::factory()
            ->create([
                'title' => 'Test Event',
            ]);
        Event::factory()
            ->create([
                'title' => 'Test Event 2',
            ]);
        $response = $this->getJson('/api/events');
        $response->assertOk();

        $response->assertJsonCount(2, 'events');

        $response->assertJsonPath('events.0.title', 'Test Event')
            ->assertJsonPath('events.1.title', 'Test Event 2');

        $response->assertJsonMissingPath('events.0.user_id')
            ->assertJsonMissingPath('events.1.user_id');
    }
}
