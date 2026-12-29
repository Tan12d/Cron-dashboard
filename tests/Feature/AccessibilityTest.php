<?php

namespace Tests\Feature;

use App\Models\Run;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_have_skip_link_title_and_current_nav_item(): void
    {
        $run = Run::factory()->create();

        $this->actingAs($run->script->agent->user)->get('/runs')
            ->assertSee('href="#main"', false)
            ->assertSee('<main id="main"', false)
            ->assertSee('<title>Runs · ', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('id="live-announcer"', false);
    }

    public function test_tables_have_captions_and_column_headers(): void
    {
        $run = Run::factory()->create();
        $user = $run->script->agent->user;

        foreach (['/runs' => 'Runs', '/agents' => 'Agents', '/scripts' => 'Scripts', '/schedules' => 'Schedules'] as $url => $caption) {
            $this->actingAs($user)->get($url)
                ->assertSee('<caption class="sr-only">'.$caption.'</caption>', false)
                ->assertSee('<th scope="col"', false)
                ->assertSee('<span class="sr-only">Actions</span>', false);
        }
    }
}
