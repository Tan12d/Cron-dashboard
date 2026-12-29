<?php

namespace App\Http\Controllers;

use App\Models\Run;
use App\Models\Schedule;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $mine = fn () => Run::whereHas('script.agent', fn ($q) => $q->where('user_id', $user->id));

        $counts = $mine()
            ->where('created_at', '>=', now()->subDay())
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $view = $request->header('X-Live') === 'dashboard' ? 'dashboard._content' : 'dashboard';

        return view($view, [
            // every status in a fixed order, zeros included, so the row never shifts
            'counts' => collect(array_keys(Run::STATUS_COLOURS))->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]),
            'failures' => $mine()->whereIn('status', ['failed', 'timeout', 'missed'])->with('script.agent')->latest()->latest('id')->limit(10)->get(),
            'agents' => $user->agents()->orderBy('name')->get(),
            'upcoming' => Schedule::whereHas('script.agent', fn ($q) => $q->where('user_id', $user->id))
                ->where('enabled', true)->whereNotNull('next_run_at')
                ->with('script.agent')->orderBy('next_run_at')->limit(5)->get(),
        ]);
    }
}
