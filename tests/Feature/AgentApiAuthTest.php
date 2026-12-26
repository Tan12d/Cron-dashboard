<?php

namespace Tests\Feature;

use App\Models\Agent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class AgentApiAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_token_is_rejected(): void
    {
        $this->postJson('/api/agent/heartbeat')->assertUnauthorized();
    }

    public function test_wrong_token_is_rejected(): void 
    {
        Agent::factory()->create(['token_hash' => hash('sha256', 'right-token')]);

        $this->withToken('wrong-token')->postJson('/api/agent/heartbeat')->assertUnauthorized();
    }

    public function test_revoked_token_is_rejected(): void 
    {
        Agent::factory()->create(['token_hash' => hash('sha256', 'abc'), 'revoked_at' => now()]);

        $this->withToken('abc')->postJson('/api/agent/heartbeat')->assertUnauthorized();
    }

    public function test_valid_token_passes(): void 
    {
        Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);

        $this->withToken('abc')->postJson('/api/agent/heartbeat')->assertNoContent();
    }

    public function test_heartbeat_updates_last_seen_at(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);

        $this->withToken('abc')->postJson('/api/agent/heartbeat')->assertNoContent();

        $this->assertTrue($agent->fresh()->isOnline());
    }

    public function test_agent_goes_offline_after_90_seconds(): void 
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $this->withToken('abc')->postJson('/api/agent/heartbeat');

        $this->travel(91)->seconds();

        $this->assertFalse($agent->fresh()->isOnline());
    }

    public function test_dashboard_shows_online_badge(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $this->withToken('abc')->postJson('/api/agent/heartbeat');

        $this->actingAs($agent->user)->get('/agents')->assertSee('Online');
    }
}
