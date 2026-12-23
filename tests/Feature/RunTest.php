<?php

namespace Tests\Feature;

use App\Models\Run;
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
}
