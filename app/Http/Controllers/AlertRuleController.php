<?php

namespace App\Http\Controllers;

use App\Models\AlertRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AlertRuleController extends Controller
{
    public function index(Request $request)
    {
        $rules = AlertRule::with('script.agent')
            ->whereIn('script_id', $request->user()->scripts()->select('scripts.id'))
            ->latest()->get();

        return view('alert-rules.index', compact('rules'));
    }

    public function create(Request $request)
    {
        return view('alert-rules.form', ['rule' => new AlertRule, 'scripts' => $request->user()->scripts]);
    }

    public function store(Request $request)
    {
        AlertRule::create($this->validated($request));

        return redirect()->route('alert-rules.index');
    }

    public function edit(Request $request, AlertRule $alertRule)
    {
        Gate::authorize('update', $alertRule->script);

        return view('alert-rules.form', ['rule' => $alertRule, 'scripts' => $request->user()->scripts]);
    }

    public function update(Request $request, AlertRule $alertRule)
    {
        Gate::authorize('update', $alertRule->script);

        $alertRule->update($this->validated($request, $alertRule));

        return redirect()->route('alert-rules.index');
    }

    public function destroy(AlertRule $alertRule)
    {
        Gate::authorize('delete', $alertRule->script);

        $alertRule->delete();

        return redirect()->route('alert-rules.index');
    }

    private function validated(Request $request, ?AlertRule $rule = null): array
    {
        $data = $request->validate([
            'script_id' => ['required', 'integer', Rule::in($request->user()->scripts()->pluck('scripts.id'))],
            'channel' => ['required', Rule::in(array_keys(AlertRule::CHANNELS)),
                Rule::unique('alert_rules')->where('script_id', $request->script_id)->ignore($rule?->id)],
        ], ['channel.unique' => 'This script already has a rule for this channel.']);

        // unchecked checkboxes are not sent at all
        return $data + ['on_fail' => $request->boolean('on_fail'), 'on_missed' => $request->boolean('on_missed')];
    }
}
