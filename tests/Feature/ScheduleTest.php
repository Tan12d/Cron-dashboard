<?php

namespace Tests\Feature;

use App\Models\Schedule;
use App\Models\Script;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleTest extends TestCase 
{
    use RefreshDatabase;

    private function payload(Script $script, array $data = []): array 
    {
        return $data + [
            'script_id' => $script->id,
            'cron_expression' => '0 2 * * *',
            'timezone' => 'Asia/Kolkata',
            'enabled' => '1',
        ];        
    }

    public function test_saving_sets_next_run_at(): void 
    {
        $script = Script::factory()->create();

        $this->actingAs($script->agent->user)->post('/schedules', $this->payload($script));

        $this->assertTrue(Schedule::first()->next_run_at->isFuture());
    }

    public function test_diabling_nulls_next_run_and_enabling_sets_it(): void 
    {
        $schedule = Schedule::factory()->create();
        $user = $schedule->script->agent->user;

        $payload = $this->payload($schedule->script);

        unset($payload['enabled']); // an unticked checkbox isn't sent at all

        $this->actingAs($user)->put("/schedules/{$schedule->id}", $payload);
        $this->assertNull($schedule->fresh()->next_run_at);

        $this->actingAs($user)->put("/schedules/{$schedule->id}", $this->payload($schedule->script));

        $this->assertTrue($schedule->fresh()->next_run_at->isFuture());
    }

    public function test_impossible_expression_is_a_form_error(): void 
    {
        $script = Script::factory()->create();
        $this->actingAs($script->agent->user)
            ->post('/schedules', $this->payload($script, ['cron_expression' => '0 0 30 2 *']))
            ->assertSessionHasErrors('cron_expression');
    }

    public function test_cannot_use_another_users_script(): void 
    {
        $script = Script::factory()->create();
        $this->actingAs(User::factory()->create())
            ->post('/schedules', $this->payload($script))
            ->assertSessionHasErrors('script_id');
    }
}