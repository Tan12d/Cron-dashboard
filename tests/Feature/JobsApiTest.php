<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Run;
use App\Models\Script;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class JobsApiTest extends TestCase
{
    use RefreshDatabase;

    public function pendingRun(Script $script): Run
    {
        return Run::factory()->create([
            'script_id' => $script->id, 'status' => 'pending',
            'started_at' => null, 'finished_at' => null, 'exit_code' => null,
        ]);
    }

    public function test_run_now_creates_pending_run(): void 
    {
        $script = Script::factory()->create();

        $this->actingAs($script->agent->user)->post(route('scripts.run', $script))->assertRedirect();

        $this->assertDatabaseHas('runs', ['script_id' => $script->id, 'status' => 'pending']);
    }

    public function test_cannot_run_another_users_script(): void 
    {
        $script = Script::factory()->create();

        $this->actingAs(User::factory()->create())->post(route('scripts.run', $script))->assertForbidden();
    }

    public function test_job_is_handed_out_only_once(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);

        $script = Script::factory()->create(['agent_id' => $agent->id, 'script_key' => 'backup.sh']);
        $run = $this->pendingRun($script);

        $this->withToken('abc')->getJson('/api/agent/jobs')
            ->assertOk()
            ->assertJsonPath('jobs.0.run_id', $run->id)
            ->assertJsonPath('jobs.0.script_key', 'backup.sh');

        $this->assertSame('running', $run->fresh()->status);

        $this->withToken('abc')->getJson('/api/agent/jobs')->assertJsonCount(0, 'jobs');
    }

    public function test_agent_only_gets_its_own_jobs(): void
    {
        Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $this->pendingRun(Script::factory()->create()); // belongs to another agent

        $this->withToken('abc')->getJson('/api/agent/jobs')->assertJsonCount(0, 'jobs');
    }
}
