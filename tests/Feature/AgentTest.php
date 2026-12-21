<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class AgentTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    public function test_guest_is_redirected(): void 
    {
        $this->get('/agents')->assertRedirect('/login');
    }

    public function test_token_is_shown_once_and_stored_hashed(): void 
    {
        $this->actingAs(User::factory()->create())
            ->post('/agents', ['name' => 'nas'])
            ->assertSessionHas('token');

        $token = session('token');
        $this->assertSame(40, strlen($token));
        $this->assertSame(hash('sha256', $token), Agent::first()->token_hash);
    }

    public function test_cannot_delete_another_users_agent(): void 
    {
        $agent = Agent::factory()->create();
        $this->actingAs(User::factory()->create())
            ->delete("/agents/{$agent->id}")->assertForbidden();
    }
}
