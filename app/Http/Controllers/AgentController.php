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

        $token = Str::random(40);
        $agent = $request->user()->agents()->make($data);
        $agent->token_hash = hash('sha256', $token); // only the hash is stored
        $agent->save();

        return redirect()->route('agents.index')->with('token', $token);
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
