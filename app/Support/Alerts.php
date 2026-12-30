<?php

namespace App\Support;

use App\Models\AlertRule;
use App\Models\Run;
use App\Models\User;
use App\Notifications\Alert;
use Illuminate\Support\Str;

class Alerts
{
    /**
     * Call once a run reaches a final status, only from the code that won the status change.
     * No spam: a rule fires on the first bad run of a streak only, and sends "recovered" on the next success.
     */
    public static function runFinished(Run $run): void
    {
        $script = $run->script()->with('agent.user')->first();
        $rules = AlertRule::where('script_id', $script->id)->get();
        if ($rules->isEmpty()) {
            return;
        }

        // shortcut: "previous" is by id, so runs of one script finishing out of order can misjudge a streak; fine at one run per slot.
        $previous = Run::where('script_id', $script->id)->where('id', '<', $run->id)
            ->whereNotIn('status', ['pending', 'running'])->latest('id')->value('status');

        foreach ($rules as $rule) {
            $watched = array_merge($rule->on_fail ? ['failed', 'timeout'] : [], $rule->on_missed ? ['missed'] : []);
            $wasBad = in_array($previous, $watched, true);

            if (in_array($run->status, $watched, true) && ! $wasBad) {
                $subject = "[Cron] {$script->name} {$run->status}";
                $lines = self::details($run, $script->agent->name);
            } elseif ($run->status === 'success' && $wasBad) {
                $subject = "[Cron] {$script->name} recovered";
                $lines = ["Succeeded again after a {$previous} run.", "Agent: {$script->agent->name}"];
            } else {
                continue;
            }

            self::send($script->agent->user, new Alert($subject, $lines, $rule->channel, route('runs.show', $run)));
        }
    }

    /** @return list<string> */
    private static function details(Run $run, string $agentName): array
    {
        return array_values(array_filter([
            "Status: {$run->status}".($run->exit_code !== null ? " (exit code {$run->exit_code})" : ''),
            "Agent: {$agentName}",
            'When: '.($run->finished_at ?? $run->scheduled_for ?? $run->created_at)?->toDayDateTimeString().' UTC',
            $run->stderr ? 'Last error output: '.Str::limit(self::tail($run->stderr), 1000) : null,
            'Further failures stay quiet until it succeeds again.',
        ]));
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
