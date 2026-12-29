<?php

namespace App\Console\Commands;

use App\Models\Run;
use App\Models\Schedule;
use App\Support\Cron;
use Illuminate\Console\Command;

class DispatchSchedules extends Command
{
    protected $signature = 'schedules:dispatch';

    protected $description = 'Create pending runs for schedules that are due and advance their next run time';

    public function handle(): int
    {
        $now = now();
        $created = 0;

        $due = Schedule::where('enabled', true)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', $now)
            ->get();

        foreach ($due as $schedule) {
            $run = new Run;
            $run->script_id = $schedule->script_id;
            $run->schedule_id = $schedule->id;
            $run->scheduled_for = $schedule->next_run_at;
            $run->save();
            $created++;

            $schedule->next_run_at = Cron::nextRuns($schedule->cron_expression, $schedule->timezone, $now)[0] ?? null;
            $schedule->save();
        }

        $this->info("Dispatched {$created} run(s).");

        return self::SUCCESS;
    }
}
