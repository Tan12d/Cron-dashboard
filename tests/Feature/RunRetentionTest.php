<?php

namespace Tests\Feature;

use App\Models\Run;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RunRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function runFrom(int $daysAgo, string $status): Run
    {
        $run = Run::factory()->create(['status' => $status]);
        $run->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        return $run;
    }

    public function test_old_finished_runs_are_pruned_and_the_rest_kept(): void
    {
        config(['cron.run_retention_days' => 30]);
        $old = $this->runFrom(31, 'failed');
        $recent = $this->runFrom(29, 'success');
        $oldPending = $this->runFrom(40, 'pending');
        $oldRunning = $this->runFrom(40, 'running');

        $this->artisan('model:prune', ['--model' => [Run::class]])->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        $this->assertModelExists($oldPending);
        $this->assertModelExists($oldRunning);
    }
}
