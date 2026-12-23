<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Runs</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <div class="bg-white shadow sm:rounded-lg">
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b">
                        <th class="p-3">Script</th>
                        <th class="p-3">Agent</th>
                        <th class="p-3">Status</th>
                        <th class="p-3">Started</th>
                        <th class="p-3">Duration</th>
                        <th class="p-3"></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($runs as $run)
                    <tr class="border-b">
                        <td class="p-3">{{ $run->script->name }}</td>
                        <td class="p-3">{{ $run->script->agent->name }}</td>
                        <td class="p-3">
                            <span class="px-2 py-1 rounded text-sm {{ \App\Models\Run::STATUS_COLOURS[$run->status] ?? '' }}">{{ $run->status }}</span>
                        </td>
                        <td class="p-3 text-sm">{{ $run->started_at?->diffForHumans() ?? '—' }}</td>
                        <td class="p-3 text-sm">{{ $run->duration_ms !== null ? number_format($run->duration_ms / 1000, 1).'s' : '—' }}</td>
                        <td class="p-3 text-right"><a class="text-indigo-600 underline" href="{{ route('runs.show', $run) }}">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-3 text-gray-500">No runs yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        {{ $runs->links() }}
    </div>
</x-app-layout>