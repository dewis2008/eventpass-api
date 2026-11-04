<?php

namespace Tests\Feature\Api;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventCancellationTest extends TestCase
{

    use RefreshDatabase;

    public function test_owner_can_cancel_published_event(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->create([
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
        $owner = User::factory()->create();
        $event = Event::factory()->create([
            'user_id' => $owner->id,
            'status' => EventStatus::Published,
        ]);
        Sanctum::actingAs($owner);
        $firstResponse = $this->patchJson("api/events/{$event->id}/cancel");
        $firstResponse->assertOk();
        $secondResponse = $this->patchJson("api/events/{$event->id}/cancel");
        $secondResponse->assertConflict();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Cancelled->value,
        ]);

    }

    public function test_other_user_cannot_cancel_other_user_event(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $event = Event::factory()->create([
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
        $event = Event::factory()->create([
            'status' => EventStatus::Published,
        ]);
        $response = $this->patchJson("api/events/{$event->id}/cancel");
        $response->assertUnauthorized();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Published->value,
        ]);
    }
}
