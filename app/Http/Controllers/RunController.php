<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Run;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RunController extends Controller
{
    public function index(Request $request) 
    {
        $runs = Run::whereHas('script.agent', fn ($q) => $q->where('user_id', $request->user()->id))
            ->with('script.agent')
            ->latest()
            ->paginate(25);

        return view('runs.index', compact('runs'));
    }

    public function show(Run $run) 
    {
        Gate::authorize('view', $run);
        $run->load('script.agent', 'schedule');

        return view('runs.show', compact('run'));
    }
}