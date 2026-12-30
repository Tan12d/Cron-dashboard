<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Script;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class ScriptTest extends TestCase
{
    use RefreshDatabase;

    private function post_script(User $user, array $data) 
    {
        return $this->actingAs($user)->post('/scripts', $data + [
            'name' => 'Backup', 'script_key' => 'backup.sh', 'timeout' => 300,
        ]);        
    }

    public function test_cannot_attach_script_to_another_users_agent(): void 
    {
        $other = Agent::factory()->create();
        $this->post_script(User::factory()->create(), ['agent_id' => $other->id])
            ->assertSessionHasErrors('agent_id');
    }

    public function test_script_key_rejects_paths(): void
    {
        $agent = Agent::factory()->create();

        $tricks = ['../etc/passwd', '/bin/sh', 'backup.sh; rm -rf /', '..', '.', 'C:\\Windows\\x.bat',
            'back up.sh', 'bäckup.sh', '$(whoami).sh', 'a|b', str_repeat('a', 101), ['backup.sh']];
        // (a trailing \n or \0 is trimmed by Laravel before validation, so it ends up harmless)
        foreach ($tricks as $key) 
        {
            $this->post_script($agent->user, ['agent_id' => $agent->id, 'script_key' => $key])
                ->assertSessionHasErrors('script_key');
        }
    }

    public function test_script_key_unique_per_agent(): void 
    {
        $script = Script::factory()->create();

        $this->post_script($script->agent->user, ['agent_id' => $script->agent_id, 'script_key' => $script->script_key])
            ->assertSessionHasErrors('script_key');
    }

    public function test_timeout_bounds(): void 
    {
        $agent = Agent::factory()->create();

        foreach([0, 86401] as $timeout) {
            $this->post_script($agent->user, ['agent_id' => $agent->id, 'timeout' => $timeout])
                ->assertSessionHasErrors('timeout');
        }
    }
}
