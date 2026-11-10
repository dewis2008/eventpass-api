<?php

namespace Tests\Feature\Api;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventPublishingTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_publish_draft_event(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Draft,
            ]);
        Sanctum::actingAs($owner);
        $response = $this->patchJson("/api/events/{$event->id}/publish");
        $response->assertOk();
        $response->assertJsonPath('event.status', 'published');
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Published->value,
        ]);
    }

    public function test_other_user_cannot_publish_event(): void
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
        Sanctum::actingAs($otherUser);
        $response = $this->patchJson("/api/events/{$event->id}/publish");
        $response->assertForbidden();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Draft->value,
        ]);

    }

    public function test_cannot_publish_already_published_event(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Published,
            ]);
        Sanctum::actingAs($owner);
        $response = $this->patchJson("/api/events/{$event->id}/publish");
        $response->assertConflict();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Published->value,
        ]);
    }

    public function test_guests_cannot_publish_event(): void
    {
        $user = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $user->id,
                'status' => EventStatus::Draft,
            ]);
        $response = $this->patchJson("/api/events/{$event->id}/publish");
        $response->assertUnauthorized();
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Draft->value,
        ]);
    }
}
