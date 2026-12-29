<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Run;
use App\Models\Schedule;
use App\Models\Script;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_shows_failures_agents_and_upcoming_runs(): void
    {
        $this->freezeSecond(); // DB stores whole seconds
        $user = User::factory()->create();
        $agent = Agent::factory()->for($user)->create(['name' => 'web-01', 'last_seen_at' => now()]);
        $script = Script::factory()->create(['agent_id' => $agent->id, 'name' => 'Nightly backup']);
        $failed = Run::factory()->create(['script_id' => $script->id, 'status' => 'failed']);
        Run::factory()->create(['script_id' => $script->id, 'status' => 'success']);
        $schedule = Schedule::factory()->create(['script_id' => $script->id]);
        $schedule->forceFill(['next_run_at' => now()->addHour()])->save();

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee(route('runs.show', $failed))
            ->assertSee('web-01')
            ->assertSee('Online')
            ->assertSee('Nightly backup')
            ->assertSee('1 hour from now');
    }

    public function test_counts_only_last_24_hours_of_own_runs(): void
    {
        $user = User::factory()->create();
        $script = Script::factory()->create(['agent_id' => Agent::factory()->for($user)->create()->id]);
        Run::factory()->count(2)->create(['script_id' => $script->id, 'status' => 'failed']);
        Run::factory()->create(['script_id' => $script->id, 'status' => 'failed', 'created_at' => now()->subDays(2)]);
        Run::factory()->count(5)->create(['status' => 'failed']); // someone else's

        $counts = $this->actingAs($user)->get('/dashboard')->viewData('counts');

        $this->assertSame(2, $counts['failed']);
        $this->assertSame(0, $counts['success']);
    }

    public function test_other_users_data_is_not_shown(): void
    {
        $theirs = Run::factory()->create(['status' => 'failed']);

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertOk()
            ->assertDontSee(route('runs.show', $theirs))
            ->assertDontSee($theirs->script->agent->name);
    }

    public function test_live_request_returns_only_the_content(): void
    {
        $agent = Agent::factory()->create(['name' => 'live-01', 'last_seen_at' => now()]);

        $this->actingAs($agent->user)->withHeader('X-Live', 'dashboard')->get('/dashboard')
            ->assertOk()
            ->assertSee('live-01')
            ->assertDontSee('<html', false);
    }
}
