<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AgentController extends Controller
{
    public function index(Request $request) 
    {
        $agents = $request->user()->agents()->latest()->get();

        if ($request->header('X-Live') === 'agents-table') {
            return view('agents._table', compact('agents'));
        }

        return view('agents.index', compact('agents'));
    }

    public function create()
    {
        return view('agents.create');
    }

    public function store(Request $request) 
    {
        $data = $request->validate([
            'name' => 'required|string|max:100'
        ]);

        $agent = $request->user()->agents()->make($data);

        return redirect()->route('agents.index')->with('token', self::newToken($agent));
    }

    /** New token, shown once; the old one stops working at once. */
    public function rotate(Agent $agent)
    {
        Gate::authorize('update', $agent);

        return redirect()->route('agents.index')->with('token', self::newToken($agent));
    }

    private static function newToken(Agent $agent): string
    {
        $token = Str::random(40);
        $agent->token_hash = hash('sha256', $token); // only the hash is stored
        $agent->save();

        return $token;
    }

    public function destroy(Agent $agent) 
    {
        Gate::authorize('delete', $agent);
        $agent->delete();

        return redirect()->route('agents.index');
    }

    public function revoke(Agent $agent) 
    {
        Gate::authorize('update', $agent);
        $agent->revoked_at = now();
        $agent->save();

        return redirect()->route('agents.index');
    }
}
