<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Run;
use App\Models\Script;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpireRunsTest extends TestCase
{
    use RefreshDatabase;

    private function runningRun(int $timeout, int $startedSecondsAgo, ?Agent $agent = null): Run
    {
        $script = Script::factory()->create(['timeout' => $timeout] + ($agent ? ['agent_id' => $agent->id] : []));

        return Run::factory()->create([
            'script_id' => $script->id, 'status' => 'running', 'started_at' => now()->subSeconds($startedSecondsAgo),
            'finished_at' => null, 'exit_code' => null, 'stdout' => null, 'stderr' => null, 'duration_ms' => null,
        ]);
    }

    public function test_dead_agents_run_ends_as_timeout(): void
    {
        $run = $this->runningRun(timeout: 60, startedSecondsAgo: 60 + 121);

        $this->artisan('runs:expire')->assertSuccessful();

        $run->refresh();
        $this->assertSame('timeout', $run->status);
        $this->assertNotNull($run->finished_at);
        $this->assertStringContainsString('no result from the agent', $run->stderr);
    }

    public function test_run_within_timeout_plus_grace_is_left_alone(): void
    {
        $run = $this->runningRun(timeout: 60, startedSecondsAgo: 60 + 100);

        $this->artisan('runs:expire');

        $this->assertSame('running', $run->fresh()->status);
    }

    public function test_finished_and_pending_runs_are_untouched(): void
    {
        $done = Run::factory()->create(['status' => 'success', 'started_at' => now()->subDay()]);

        $this->artisan('runs:expire');

        $this->assertSame('success', $done->fresh()->status);
    }

    public function test_late_report_after_expiry_is_rejected(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $run = $this->runningRun(timeout: 10, startedSecondsAgo: 500, agent: $agent);
        $this->artisan('runs:expire');

        $this->withToken('abc')->postJson('/api/agent/runs', ['run_id' => $run->id, 'status' => 'success'])
            ->assertStatus(409);

        $this->assertSame('timeout', $run->fresh()->status);
    }
}
