<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\{Agent, Run, Script};

class ModelRelationsTest extends TestCase
{
    use RefreshDatabase;
    
    /**
     * A basic feature test example.
     */
    public function test_relations_and_cascade(): void
    {
        $run = Run::factory()->create();
        $agent = $run->script->agent;

        $this->assertTrue($agent->user->agents->contains($agent));
        $agent->delete();
        $this->assertSame(0, Script::count());
        $this->assertSame(0, Run::count());
    }

    public function test_online_within_90_seconds(): void 
    {
        $this->assertTrue(Agent::factory()->make(['last_seen_at' => now()->subSeconds(60)])->isOnline());
        $this->assertFalse(Agent::factory()->make(['last_seen_at' => now()->subSeconds(120)])->isOnline());
        $this->assertFalse(Agent::factory()->make(['last_seen_at' => null])->isOnline());
    }
}
