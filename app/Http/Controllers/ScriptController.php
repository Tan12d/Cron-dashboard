<?php

namespace App\Http\Controllers;

use App\Models\Run;
use App\Models\Script;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ScriptController extends Controller
{
    public function index(Request $request)
    {
        $scripts = $request->user()->scripts()->with('agent')->latest()->get();

        return view('scripts.index', compact('scripts'));
    }

    public function create(Request $request)
    {
        return view('scripts.form', [
            'script' => new Script,
            'agents' => $request->user()->agents,
        ]);
    }

    public function store(Request $request)
    {
        Script::create($this->validated($request));

        return redirect()->route('scripts.index');
    }

    public function edit(Request $request, Script $script)
    {
        Gate::authorize('update', $script);

        return view('scripts.form', [
            'script' => $script,
            'agents' => $request->user()->agents,
        ]);
    }

    public function update(Request $request, Script $script)
    {
        Gate::authorize('update', $script);

        $script->update($this->validated($request, $script));

        return redirect()->route('scripts.index');
    }

    public function destroy(Script $script)
    {
        Gate::authorize('delete', $script);

        $script->delete();

        return redirect()->route('scripts.index');
    }

    public function runNow(Script $script) 
    {
        Gate::authorize('update', $script); // only the owner can trigger it

        $run = new Run;
        $run->script_id = $script->id; // status defaults to 'pending' in the DB
        $run->save();

        return redirect()->route('runs.show', $run)->with('status', 'Run queued.');
    }

    private function validated(Request $request, ?Script $script = null): array
    {
        return $request->validate([
            'agent_id' => ['required', Rule::exists('agents', 'id')->where('user_id', $request->user()->id)],
            'name' => 'required|string|max:100',
            // a file name only: no slashes, spaces or ; — the agent maps it to its own allowlist
            'script_key' => ['required', 'regex:/\A[A-Za-z0-9._-]{1,100}\z/', 'not_regex:/\A\.+\z/', // not "." or ".."
                Rule::unique('scripts')->where('agent_id', $request->agent_id)->ignore($script?->id)],
            'timeout' => 'required|integer|min:1|max:86400',
        ]);
    }
}
