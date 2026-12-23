<?php

namespace App\Http\Controllers;

use App\Models\Schedule;
use App\Support\Cron;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ScheduleController extends Controller 
{
    public function index(Request $request) 
    {
        $schedules = Schedule::whereHas('script.agent', fn ($q) => $q->where('user_id', $request->user()->id))
            ->with('script')->latest()->get();

        return view('schedules.index', compact('schedules'));
    }

    public function create(Request $request)
    {
        return view('schedules.form', [
            'schedule' => new Schedule, 
            'scripts' => $request->user()->scripts
        ]);
    }

    public function store(Request $request) 
    {
        $this->save($request, new Schedule);

        return redirect()->route('schedules.index');
    }

    public function edit(Request $request, Schedule $schedule) 
    {
        Gate::authorize('update', $schedule);

        return view('schedules.form', [
            'schedule' => $schedule, 'scripts' => $request->user()->scripts
        ]);
    }

    public function update(Request $request, Schedule $schedule) 
    {
        Gate::authorize('update', $schedule);

        $this->save($request, $schedule);

        return redirect()->route('schedules.index');
    }

    public function destroy(Schedule $schedule)
    {
        Gate::authorize('delete', $schedule);
        $schedule->delete();

        return redirect()->route('schedules.index');
    }

    private function save(Request $request, Schedule $schedule): void 
    {
        $data = $request->validate([
            'script_id' => ['required', Rule::exists('scripts', 'id')
                ->whereIn('agent_id', $request->user()->agents()->pluck('id'))],
            'cron_expression'=> ['required', 'string', 'max:100', function ($attribute, $value, $fail) {
                // timezone can't make a never-firing expression fire, so UTC is enough here
                if (! Cron::nextRuns($value, 'UTC', now())) {
                    $fail('This cron expression is invalid or never runs.');
                }
            }],
            'timezone' => 'required|timezone',
        ]);

        $schedule->fill($data);
        $schedule->enabled = $request->boolean('enabled');
        $schedule->next_run_at = $schedule->enabled 
            ? Cron::nextRuns($schedule->cron_expression, $schedule->timezone, now())[0]
            : null; // disabled: the scheduler (Week 3) skips it; re-enabling recomputes from now
        $schedule->save();
    }
}