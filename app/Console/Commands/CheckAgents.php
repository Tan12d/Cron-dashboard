<?php

namespace App\Console\Commands;

use App\Models\Agent;
use App\Notifications\Alert;
use App\Support\Alerts;
use Illuminate\Console\Command;

class CheckAgents extends Command
{
    /** An agent polls every ~30 s; this much silence means the machine or the agent is down. */
    public const DEAD_AFTER_SECONDS = 300;

    protected $signature = 'agents:check';

    protected $description = 'Alert once when an agent goes silent, and again when it comes back';

    public function handle(): int
    {
        $now = now();
        $cutoff = $now->copy()->subSeconds(self::DEAD_AFTER_SECONDS);

        // Never-seen agents (not set up yet) and revoked ones are not "dead".
        Agent::with('user')->whereNull('revoked_at')->whereNull('dead_alerted_at')
            ->where('last_seen_at', '<=', $cutoff)
            ->each(function (Agent $agent) use ($now) {
                if (Agent::whereKey($agent->id)->whereNull('dead_alerted_at')->update(['dead_alerted_at' => $now])) {
                    $this->notify($agent, "[Cron] Agent {$agent->name} is silent",
                        ['Last seen: '.$agent->last_seen_at->toDayDateTimeString().' UTC', 'Its scheduled runs will be marked missed until it is back.']);
                }
            });

        Agent::with('user')->whereNotNull('dead_alerted_at')->whereColumn('last_seen_at', '>', 'dead_alerted_at')
            ->each(function (Agent $agent) {
                if (Agent::whereKey($agent->id)->whereNotNull('dead_alerted_at')->update(['dead_alerted_at' => null])) {
                    $this->notify($agent, "[Cron] Agent {$agent->name} is back", ['Last seen: '.$agent->last_seen_at->toDayDateTimeString().' UTC']);
                }
            });

        return self::SUCCESS;
    }

    /** Agent alerts aren't tied to a script's rules: email the owner, plus Slack when a webhook is set. */
    private function notify(Agent $agent, string $subject, array $lines): void
    {
        $channels = config('services.slack.alert_webhook_url') ? ['mail', 'slack'] : ['mail'];

        foreach ($channels as $channel) {
            Alerts::send($agent->user, new Alert($subject, $lines, $channel, route('agents.index')));
        }
    }
}
