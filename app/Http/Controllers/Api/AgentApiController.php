<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Run;
use App\Support\Alerts;
use Illuminate\Http\Request;

class AgentApiController extends Controller
{
    public function heartbeat(Request $request) 
    {
        $agent = $request->attributes->get('agent'); // set by the AuthenticateAgent middleware

        $agent->forceFill(['last_seen_at' => now()])->save(); // last_seen_at isn't fillable, on purpose

        return response()->noContent();
    }

    public function jobs(Request $request) 
    {
        $agent = $request->attributes->get('agent');
        $agent->forceFill(['last_seen_at' => now()])->save(); // polling also counts as alive

        $pending = Run::with('script')
            ->where('status', 'pending')
            ->whereHas('script', fn ($q) => $q->where('agent_id', $agent->id))
            ->oldest()
            ->limit(max(1, min(10, (int) $request->query('limit', 10)))) // agent asks for as many as it has free workers
            ->get();

        // Atomic claim: only the request whose UPDATE changes the row gets the run.
        $claimed = $pending->filter(fn (Run $run) => Run::whereKey($run->id)
            ->where('status', 'pending')
            ->update(['status' => 'running', 'started_at' => now()]) == 1);

        return response()->json([
            'jobs' => $claimed->map(fn (Run $run) => [
                'run_id' => $run->id,
                'script_key' => $run->script->script_key,
                'timeout' => $run->script->timeout,
            ])->values(),
        ]);
    }

    public function report(Request $request)
    {
        $agent = $request->attributes->get('agent');

        $data = $request->validate([
            'run_id' => ['required', 'integer'],
            'status' => ['required', 'in:success,failed,timeout'],
            'exit_code' => ['nullable', 'integer'],
            'stdout' => ['nullable', 'string'],
            'stderr' => ['nullable', 'string'],
        ]);

        $run = Run::whereKey($data['run_id'])
            ->whereHas('script', fn ($q) => $q->where('agent_id', $agent->id))
            ->firstOrFail(); // 404 if it isn't this agent's run

        $updated = Run::whereKey($run->id)->where('status', 'running')->update([
            'status' => $data['status'],
            'exit_code' => $data['exit_code'] ?? null,
            'stdout' => self::truncate($data['stdout'] ?? null),
            'stderr' => self::truncate($data['stderr'] ?? null),
            'finished_at' => now(),
            'duration_ms' => (int) $run->started_at?->diffInMilliseconds(now()),
        ]);

        abort_if($updated === 0, 409, 'Run is not running.');

        $agent->forceFill(['last_seen_at' => now()])->save();

        Alerts::runFinished($run->fresh());

        return response()->noContent();
    }

    private static function truncate(?string $text): ?string
    {
        $max = 60000; // TEXT column holds 65,535 bytes

        if ($text === null || strlen($text) <= $max) {
            return $text;
        }

        return "[truncated]\n".mb_strcut($text, -$max); // keep the end; mb_strcut never splits a UTF-8 char
    }
}
