<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_me()
    {
        $response = $this->getJson('/api/me');
        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_access_me()
    {
        $user = User::factory()
            ->create();
        Sanctum::actingAs($user);
        $response = $this->getJson('/api/me');
        $response->assertOk();
        $response->assertJsonPath('user.id', $user->id);
    }
}
