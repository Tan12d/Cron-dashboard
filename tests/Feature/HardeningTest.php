<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_api_returns_429_after_120_requests_a_minute(): void
    {
        Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);

        for ($i = 0; $i < 120; $i++) {
            $this->withToken('abc')->postJson('/api/agent/heartbeat')->assertNoContent();
        }
        $this->withToken('abc')->postJson('/api/agent/heartbeat')->assertStatus(429)->assertHeader('Retry-After');

        $this->travel(61)->seconds();
        $this->withToken('abc')->postJson('/api/agent/heartbeat')->assertNoContent();
    }

    public function test_made_up_tokens_from_one_ip_are_limited_too(): void
    {
        for ($i = 0; $i < 300; $i++) {
            $this->withToken("guess-$i")->postJson('/api/agent/heartbeat')->assertStatus(401);
        }
        $this->withToken('guess-x')->postJson('/api/agent/heartbeat')->assertStatus(429);
    }

    public function test_rotate_token_replaces_it_and_old_one_stops_working(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'old')]);

        $this->actingAs($agent->user)->patch("/agents/{$agent->id}/rotate")
            ->assertRedirect('/agents')->assertSessionHas('token');
        $new = session('token');

        $this->assertSame(hash('sha256', $new), $agent->fresh()->token_hash);
        $this->withToken('old')->postJson('/api/agent/heartbeat')->assertStatus(401);
        $this->withToken($new)->postJson('/api/agent/heartbeat')->assertNoContent();
    }

    public function test_only_the_owner_can_rotate(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'old')]);

        $this->actingAs(User::factory()->create())->patch("/agents/{$agent->id}/rotate")->assertForbidden();
        $this->assertSame(hash('sha256', 'old'), $agent->fresh()->token_hash);
    }

    public function test_web_pages_send_security_headers(): void
    {
        $this->get('/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin');
    }
}
