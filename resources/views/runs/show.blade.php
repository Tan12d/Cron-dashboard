<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Run #{{ $run->id }}: {{ $run->script->name }}</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <div class="bg-white shadow sm:rounded-lg p-6 grid grid-cols-2 gap-4 text-sm">
            <div><span class="text-gray-500">Status</span><br>
                <x-status-badge :status="$run->status" /></div>
            <div><span class="text-gray-500">Agent</span><br>{{ $run->script->agent->name }}</div>
            <div><span class="text-gray-500">Scheduled for (UTC)</span><br>{{ $run->scheduled_for ?? 'Manual run' }}</div>
            <div><span class="text-gray-500">Exit code</span><br>{{ $run->exit_code ?? '—' }}</div>
            <div><span class="text-gray-500">Started (UTC)</span><br>{{ $run->started_at ?? '—' }}</div>
            <div><span class="text-gray-500">Finished (UTC)</span><br>{{ $run->finished_at ?? '—' }}</div>
        </div>

        <x-log-view title="stdout" id="stdout" :text="$run->stdout"
                    :download="$run->stdout ? route('runs.output', [$run, 'stdout']) : null" />

        <x-log-view title="stderr" id="stderr" :text="$run->stderr" tone="text-red-200"
                    :download="$run->stderr ? route('runs.output', [$run, 'stderr']) : null" />

        <a href="{{ route('runs.index') }}" class="text-indigo-600 underline">← All runs</a>
    </div>
</x-app-layout>