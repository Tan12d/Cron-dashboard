<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Run;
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
            ->limit(10)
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
}
