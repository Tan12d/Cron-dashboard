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

    private function runningRunFor(Agent $agent): Run
    {
        $script = Script::factory()->create(['agent_id' => $agent->id]);

        return Run::factory()->create([
            'script_id' => $script->id, 'status' => 'running', 'started_at' => now(),
            'finished_at' => null, 'exit_code' => null, 'stdout' => null,
        ]);
    }

    public function test_owning_agent_can_report_result(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $run = $this->runningRunFor($agent);

        $this->withToken('abc')->postJson('/api/agent/runs', [
            'run_id' => $run->id, 'status' => 'success', 'exit_code' => 0, 'stdout' => 'done',
        ])->assertNoContent();

        $run->refresh();
        $this->assertSame('success', $run->status);
        $this->assertSame('done', $run->stdout);
        $this->assertNotNull($run->finished_at);
    }

    public function test_other_agent_cannot_report(): void
    {
        $run = $this->runningRunFor(Agent::factory()->create());
        Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);

        $this->withToken('abc')->postJson('/api/agent/runs', ['run_id' => $run->id, 'status' => 'success'])
            ->assertNotFound();

        $this->assertSame('running', $run->fresh()->status);
    }

    public function test_run_can_only_be_reported_once(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $run = $this->runningRunFor($agent);
        $body = ['run_id' => $run->id, 'status' => 'failed', 'exit_code' => 1];

        $this->withToken('abc')->postJson('/api/agent/runs', $body)->assertNoContent();
        $this->withToken('abc')->postJson('/api/agent/runs', $body)->assertStatus(409);
    }

    public function test_long_output_is_truncated_keeping_the_end(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $run = $this->runningRunFor($agent);

        $this->withToken('abc')->postJson('/api/agent/runs', [
            'run_id' => $run->id, 'status' => 'success', 'stdout' => str_repeat('a', 70000).'THE END',
        ])->assertNoContent();

        $stdout = $run->fresh()->stdout;
        $this->assertStringStartsWith('[truncated]', $stdout);
        $this->assertStringEndsWith('THE END', $stdout);
        $this->assertLessThanOrEqual(65535, strlen($stdout));
    }

    public function test_invalid_status_is_rejected(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $run = $this->runningRunFor($agent);

        $this->withToken('abc')->postJson('/api/agent/runs', ['run_id' => $run->id, 'status' => 'hacked'])
            ->assertUnprocessable();
    }

    public function test_limit_caps_how_many_jobs_are_claimed(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $script = Script::factory()->create(['agent_id' => $agent->id]);
        $this->pendingRun($script);
        $this->pendingRun($script);

        $this->withToken('abc')->getJson('/api/agent/jobs?limit=1')->assertJsonCount(1, 'jobs');
        $this->withToken('abc')->getJson('/api/agent/jobs?limit=0')->assertJsonCount(1, 'jobs'); // floor of 1
        $this->assertSame(0, Run::where('status', 'pending')->count());
    }
}
