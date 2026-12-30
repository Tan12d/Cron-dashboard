<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AlertRule;
use App\Models\Run;
use App\Models\Script;
use App\Notifications\Alert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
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

    public function test_pending_run_not_picked_up_in_time_is_missed_and_alerts(): void
    {
        Notification::fake();
        $old = Run::factory()->create(['status' => 'pending', 'started_at' => null, 'finished_at' => null, 'stderr' => null]);
        $old->forceFill(['created_at' => now()->subSeconds(301)])->save();
        $fresh = Run::factory()->create(['status' => 'pending', 'script_id' => $old->script_id, 'started_at' => null, 'finished_at' => null]);
        AlertRule::create(['script_id' => $old->script_id, 'channel' => 'mail', 'on_fail' => false, 'on_missed' => true]);

        $this->artisan('runs:expire')->expectsOutputToContain('marked 1 missed')->assertSuccessful();

        $this->assertSame('missed', $old->fresh()->status);
        $this->assertStringContainsString('not picked up', $old->fresh()->stderr);
        $this->assertSame('pending', $fresh->fresh()->status);
        Notification::assertSentToTimes($old->script->agent->user, Alert::class, 1);
    }

    public function test_missed_run_cannot_be_claimed_or_reported_later(): void
    {
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $script = Script::factory()->create(['agent_id' => $agent->id]);
        $run = Run::factory()->create(['script_id' => $script->id, 'status' => 'pending', 'started_at' => null, 'finished_at' => null]);
        $run->forceFill(['created_at' => now()->subHour()])->save();

        $this->artisan('runs:expire');

        $this->withToken('abc')->getJson('/api/agent/jobs')->assertJson(['jobs' => []]);
        $this->withToken('abc')->postJson('/api/agent/runs', ['run_id' => $run->id, 'status' => 'success'])->assertStatus(409);
    }
}
