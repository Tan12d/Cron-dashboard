<?php

namespace App\Console\Commands;

use App\Models\Run;
use App\Support\Alerts;
use Illuminate\Console\Command;

class ExpireRuns extends Command
{
    /** Extra time past the script's timeout for the agent to kill the script and report. */
    public const GRACE_SECONDS = 120;

    protected $signature = 'runs:expire';

    protected $description = 'Mark runs whose agent never reported back as timed out';

    public function handle(): int
    {
        $now = now();
        $expired = 0;

        Run::with('script')
            ->where('status', 'running')
            ->whereNotNull('started_at')
            ->get()
            ->filter(fn (Run $run) => $run->started_at->copy()->addSeconds($run->script->timeout + self::GRACE_SECONDS)->lte($now))
            ->each(function (Run $run) use ($now, &$expired) {
                // Conditional: if the agent reports at the same moment, whichever update lands first wins.
                $won = Run::whereKey($run->id)->where('status', 'running')->update([
                    'status' => 'timeout',
                    'finished_at' => $now,
                    'duration_ms' => (int) $run->started_at->diffInMilliseconds($now),
                    'stderr' => trim(($run->stderr ?? '')."\n[no result from the agent within the timeout + ".self::GRACE_SECONDS.'s]'),
                    'updated_at' => $now,
                ]);
                if ($won) {
                    $expired++;
                    Alerts::runFinished($run->fresh());
                }
            });

        $this->info("Expired {$expired} run(s).");

        return self::SUCCESS;
    }
}
