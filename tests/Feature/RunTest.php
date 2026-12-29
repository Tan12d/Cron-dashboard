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

    public function test_log_viewer_numbers_lines_and_links_download(): void
    {
        $run = Run::factory()->create(['stdout' => "first\nsecond\nthird", 'stderr' => null]);

        $this->actingAs($run->script->agent->user)->get(route('runs.show', $run))
            ->assertOk()
            ->assertSee('3 lines')
            ->assertSeeInOrder(['first', 'second', 'third'])
            ->assertSee(route('runs.output', [$run, 'stdout']))
            ->assertDontSee(route('runs.output', [$run, 'stderr']));
    }

    public function test_output_downloads_as_plain_text_attachment(): void
    {
        $run = Run::factory()->create(['stdout' => '<script>alert(1)</script>']);

        $response = $this->actingAs($run->script->agent->user)->get(route('runs.output', [$run, 'stdout']));

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload("run-{$run->id}-stdout.txt");
        $this->assertSame('<script>alert(1)</script>', $response->getContent());
    }

    public function test_cannot_download_another_users_output(): void
    {
        $run = Run::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('runs.output', [$run, 'stdout']))->assertForbidden();
    }

    public function test_only_stdout_and_stderr_can_be_downloaded(): void
    {
        $run = Run::factory()->create();

        $this->actingAs($run->script->agent->user)->get("/runs/{$run->id}/output/status")->assertNotFound();
    }

    public function test_live_request_returns_only_the_table_with_filters_applied(): void
    {
        $failed = Run::factory()->create(['status' => 'failed']);
        $ok = Run::factory()->create(['script_id' => $failed->script_id, 'status' => 'success']);

        $response = $this->actingAs($failed->script->agent->user)
            ->withHeader('X-Live', 'runs-table')
            ->get(route('runs.index', ['status' => 'failed']));

        $response->assertOk()
            ->assertSee(route('runs.show', $failed))
            ->assertDontSee(route('runs.show', $ok))
            ->assertDontSee('<html', false)
            ->assertDontSee('name="status"', false); // no filter form, just the table
    }

    public function test_index_marks_the_table_as_live(): void
    {
        $run = Run::factory()->create();

        $this->actingAs($run->script->agent->user)->get(route('runs.index'))
            ->assertSee('data-live="runs-table"', false);
    }

    public function test_live_request_from_guest_is_redirected_not_rendered(): void
    {
        $this->withHeader('X-Live', 'runs-table')->get(route('runs.index'))->assertRedirect('/login');
    }

    public function test_unfinished_run_detail_is_live_and_says_keep_polling(): void
    {
        $run = Run::factory()->create(['status' => 'running', 'finished_at' => null]);
        $user = $run->script->agent->user;

        $this->actingAs($user)->get(route('runs.show', $run))->assertSee('data-live="run-detail"', false);
        $this->actingAs($user)->withHeader('X-Live', 'run-detail')->get(route('runs.show', $run))
            ->assertOk()->assertHeader('X-Live-Stop', '0')->assertDontSee('<html', false);
    }

    public function test_finished_run_detail_stops_polling(): void
    {
        $run = Run::factory()->create(['status' => 'success']);
        $user = $run->script->agent->user;

        $this->actingAs($user)->get(route('runs.show', $run))->assertDontSee('data-live="run-detail"', false);
        $this->actingAs($user)->withHeader('X-Live', 'run-detail')->get(route('runs.show', $run))
            ->assertHeader('X-Live-Stop', '1');
    }

    public function test_live_run_detail_of_another_user_is_forbidden(): void
    {
        $run = Run::factory()->create(['status' => 'running']);

        $this->actingAs(User::factory()->create())->withHeader('X-Live', 'run-detail')
            ->get(route('runs.show', $run))->assertForbidden();
    }
}
