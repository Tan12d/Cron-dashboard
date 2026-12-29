<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Run;
use App\Models\Script;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class RunTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_shows_only_own_runs(): void
    {
        $mine = Run::factory()->create();
        $theirs = Run::factory()->create();

        $this->actingAs($mine->script->agent->user)->get('/runs')
            ->assertOk()
            ->assertSee(route('runs.show', $mine))
            ->assertDontSee(route('runs.show', $theirs));
    }

    public function test_cannot_view_another_users_run(): void 
    {
        $run = Run::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get("/runs/{$run->id}")->assertForbidden();
    }

    public function test_output_is_escaped(): void 
    {
        $run = Run::factory()->create(['stdout' => '<script>alert(1)</script>']);

        $this->actingAs($run->script->agent->user)->get("/runs/{$run->id}")
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_filters_by_agent_script_status_and_date(): void
    {
        $user = User::factory()->create();
        $agentA = Agent::factory()->for($user)->create();
        $agentB = Agent::factory()->for($user)->create();
        $scriptA = Script::factory()->create(['agent_id' => $agentA->id]);
        $scriptB = Script::factory()->create(['agent_id' => $agentB->id]);

        $old = Run::factory()->create(['script_id' => $scriptA->id, 'status' => 'success', 'created_at' => '2027-01-01 10:00:00']);
        $failed = Run::factory()->create(['script_id' => $scriptA->id, 'status' => 'failed', 'created_at' => '2027-01-05 10:00:00']);
        $other = Run::factory()->create(['script_id' => $scriptB->id, 'status' => 'success', 'created_at' => '2027-01-05 11:00:00']);

        $see = fn (array $query, array $yes, array $no) => tap($this->actingAs($user)->get(route('runs.index', $query))->assertOk(),
            function ($response) use ($yes, $no) {
                foreach ($yes as $run) $response->assertSee(route('runs.show', $run));
                foreach ($no as $run) $response->assertDontSee(route('runs.show', $run));
            });

        $see(['agent' => $agentA->id], [$old, $failed], [$other]);
        $see(['script' => $scriptB->id], [$other], [$old, $failed]);
        $see(['status' => 'failed'], [$failed], [$old, $other]);
        $see(['from' => '2027-01-05', 'to' => '2027-01-05'], [$failed, $other], [$old]);
        $see(['agent' => $agentA->id, 'status' => 'success'], [$old], [$failed, $other]);
    }

    public function test_filtering_by_another_users_agent_shows_nothing_of_theirs(): void
    {
        $theirs = Run::factory()->create();
        $me = User::factory()->create();

        $this->actingAs($me)->get(route('runs.index', ['agent' => $theirs->script->agent_id]))
            ->assertOk()
            ->assertDontSee(route('runs.show', $theirs));
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get(route('runs.index', ['status' => 'hacked']))->assertSessionHasErrors('status');
        $this->actingAs($me)->get(route('runs.index', ['from' => '2027-01-05', 'to' => '2027-01-01']))->assertSessionHasErrors('to');
    }

    public function test_filters_survive_pagination(): void
    {
        $run = Run::factory()->create(['status' => 'failed']);
        Run::factory()->count(25)->create(['script_id' => $run->script_id, 'status' => 'failed']);

        $this->actingAs($run->script->agent->user)->get(route('runs.index', ['status' => 'failed']))
            ->assertSee('status=failed&amp;page=2', false);
    }
}
