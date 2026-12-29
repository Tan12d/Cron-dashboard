<?php

namespace App\Http\Controllers;

use App\Models\Run;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RunController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $filters = $request->validate([
            'agent' => ['nullable', 'integer'],
            'script' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(Run::STATUS_COLOURS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        // Always scoped to the user's own runs; a foreign agent or script id just matches nothing.
        $runs = Run::whereHas('script.agent', fn ($q) => $q->where('user_id', $user->id))
            ->when($filters['agent'] ?? null, fn ($q, $id) => $q->whereHas('script', fn ($s) => $s->where('agent_id', $id)))
            ->when($filters['script'] ?? null, fn ($q, $id) => $q->where('script_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d, 'UTC')->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', Carbon::parse($d, 'UTC')->addDay()->startOfDay()))
            ->with('script.agent')
            ->latest()
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        if ($request->header('X-Live') === 'runs-table') {
            return view('runs._table', ['runs' => $runs]); // just the table, for the live refresh
        }

        return view('runs.index', [
            'runs' => $runs,
            'filters' => $filters,
            'agents' => $user->agents()->orderBy('name')->get(['id', 'name']),
            'scripts' => $user->scripts()->orderBy('scripts.name')->get(['scripts.id', 'scripts.name']),
            'statuses' => array_keys(Run::STATUS_COLOURS),
        ]);
    }

    public function show(Run $run)
    {
        Gate::authorize('view', $run);
        $run->load('script.agent', 'schedule');

        if (request()->header('X-Live') === 'run-detail') {
            // once the run has finished the page has nothing left to wait for
            return response()->view('runs._detail', compact('run'))->header('X-Live-Stop', $run->isFinished() ? '1' : '0');
        }

        return view('runs.show', compact('run'));
    }

    public function output(Run $run, string $stream)
    {
        Gate::authorize('view', $run);

        return response($run->{$stream} ?? '', 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"run-{$run->id}-{$stream}.txt\"",
            'X-Content-Type-Options' => 'nosniff', // script output is untrusted: never let a browser render it
        ]);
    }
}
