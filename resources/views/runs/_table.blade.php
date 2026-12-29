<table class="w-full text-left"><caption class="sr-only">Runs</caption>
    <thead>
        <tr class="border-b">
            <th scope="col" class="p-3">Script</th>
            <th scope="col" class="p-3">Agent</th>
            <th scope="col" class="p-3">Status</th>
            <th scope="col" class="p-3">Started</th>
            <th scope="col" class="p-3">Duration</th>
            <th scope="col" class="p-3"><span class="sr-only">Actions</span></th>
        </tr>
    </thead>
    <tbody>
    @forelse ($runs as $run)
        <tr class="border-b">
            <td class="p-3">{{ $run->script->name }}</td>
            <td class="p-3">{{ $run->script->agent->name }}</td>
            <td class="p-3">
                <x-status-badge :status="$run->status" />
            </td>
            <td class="p-3 text-sm">{{ $run->started_at?->diffForHumans() ?? '—' }}</td>
            <td class="p-3 text-sm">{{ $run->duration_ms !== null ? number_format($run->duration_ms / 1000, 1).'s' : '—' }}</td>
            <td class="p-3 text-right"><a class="text-indigo-600 underline" href="{{ route('runs.show', $run) }}">View</a></td>
        </tr>
    @empty
        <tr><td colspan="6" class="p-3 text-gray-500">No runs match.</td></tr>
    @endforelse
    </tbody>
</table>
