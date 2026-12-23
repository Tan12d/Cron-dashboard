<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Run #{{ $run->id }}: {{ $run->script->name }}</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <div class="bg-white shadow sm:rounded-lg p-6 grid grid-cols-2 gap-4 text-sm">
            <div><span class="text-gray-500">Status</span><br>
                <span class="px-2 py-1 rounded {{ \App\Models\Run::STATUS_COLOURS[$run->status] ?? '' }}">{{ $run->status }}</span></div>
            <div><span class="text-gray-500">Agent</span><br>{{ $run->script->agent->name }}</div>
            <div><span class="text-gray-500">Scheduled for (UTC)</span><br>{{ $run->scheduled_for ?? 'Manual run' }}</div>
            <div><span class="text-gray-500">Exit code</span><br>{{ $run->exit_code ?? '—' }}</div>
            <div><span class="text-gray-500">Started (UTC)</span><br>{{ $run->started_at ?? '—' }}</div>
            <div><span class="text-gray-500">Finished (UTC)</span><br>{{ $run->finished_at ?? '—' }}</div>
        </div>

        <div class="bg-white shadow sm:rounded-lg p-6">
            <h3 class="font-semibold mb-2">stdout</h3>
            <pre class="bg-gray-900 text-gray-100 p-4 rounded overflow-x-auto text-sm">{{ $run->stdout ?: '(empty)' }}</pre>
        </div>

        <div class="bg-white shadow sm:rounded-lg p-6">
            <h3 class="font-semibold mb-2">stderr</h3>
            <pre class="bg-gray-900 text-red-200 p-4 rounded overflow-x-auto text-sm">{{ $run->stderr ?: '(empty)' }}</pre>
        </div>

        <a href="{{ route('runs.index') }}" class="text-indigo-600 underline">← All runs</a>
    </div>
</x-app-layout>