<?php

namespace App\Support;

use App\Models\AlertRule;
use App\Models\Run;
use App\Models\User;
use App\Notifications\Alert;
use Illuminate\Support\Str;

class Alerts
{
    /** Call once a run reaches a final status, only from the code that won the status change. */
    public static function runFinished(Run $run): void
    {
        $flag = match ($run->status) {
            'failed', 'timeout' => 'on_fail',
            'missed' => 'on_missed',
            default => null,
        };
        if ($flag === null) {
            return;
        }

        $script = $run->script()->with('agent.user')->first();
        $rules = AlertRule::where('script_id', $script->id)->where($flag, true)->get();
        if ($rules->isEmpty()) {
            return;
        }

        $lines = array_filter([
            "Status: {$run->status}".($run->exit_code !== null ? " (exit code {$run->exit_code})" : ''),
            "Agent: {$script->agent->name}",
            'When: '.($run->finished_at ?? $run->scheduled_for ?? $run->created_at)?->toDayDateTimeString().' UTC',
            $run->stderr ? 'Last error output: '.Str::limit(self::tail($run->stderr), 1000) : null,
        ]);

        foreach ($rules as $rule) {
            self::send($script->agent->user, new Alert(
                "[Cron] {$script->name} {$run->status}", array_values($lines), $rule->channel, route('runs.show', $run),
            ));
        }
    }

    /** A broken mail server or webhook must never break the agent API or a scheduled command. */
    public static function send(User $user, Alert $alert): void
    {
        try {
            $user->notify($alert);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function tail(string $text, int $lines = 10): string
    {
        return implode("\n", array_slice(explode("\n", trim($text)), -$lines));
    }
}
