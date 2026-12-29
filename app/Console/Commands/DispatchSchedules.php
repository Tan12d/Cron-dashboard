<?php

namespace App\Console\Commands;

use App\Models\Run;
use App\Models\Schedule;
use App\Support\Cron;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DispatchSchedules extends Command
{
    protected $signature = 'schedules:dispatch';

    protected $description = 'Create pending runs for schedules that are due and advance their next run time';

    public function handle(): int
    {
        $now = now();
        $created = 0;

        Schedule::where('enabled', true)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', $now)
            ->each(function (Schedule $schedule) use ($now, &$created) {
                $created += (int) $this->dispatchOne($schedule, $now);
            });

        $this->info("Dispatched {$created} run(s).");

        return self::SUCCESS;
    }

    /** Claim the schedule's current slot and queue one run for it. False if another dispatcher got there first. */
    public function dispatchOne(Schedule $schedule, CarbonInterface $now): bool
    {
        $slot = $schedule->next_run_at;
        // From now, not from the slot: after downtime this skips the backlog, so one catch-up run, not hundreds.
        $next = Cron::nextAfter($schedule->cron_expression, $schedule->timezone, $now, $slot);

        return DB::transaction(function () use ($schedule, $slot, $next) {
            // Only the dispatcher that still sees the old slot moves it; a concurrent one updates 0 rows.
            $claimed = Schedule::whereKey($schedule->id)
                ->where('enabled', true)
                ->where('next_run_at', $slot)
                ->update(['next_run_at' => $next, 'updated_at' => now()]);

            if ($claimed !== 1) {
                return false;
            }

            // unique(schedule_id, scheduled_for) is the backstop: a slot can never get two runs.
            return Run::insertOrIgnore([
                'script_id' => $schedule->script_id,
                'schedule_id' => $schedule->id,
                'scheduled_for' => $slot,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]) === 1;
        });
    }
}
