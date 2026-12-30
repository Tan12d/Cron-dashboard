<table class="w-full text-left"><caption class="sr-only">Agents</caption>
    <thead><tr class="border-b"><th scope="col" class="p-3">Name</th><th scope="col" class="p-3">Status</th><th scope="col" class="p-3"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    @forelse ($agents as $agent)
        <tr class="border-b">
            <td class="p-3">{{ $agent->name }}</td>
            <td class="p-3">
                @if ($agent->revoked_at)
                    <span class="text-red-600">Revoked</span>
                @elseif ($agent->isOnline())
                    <span class="text-green-600">Online</span>
                @else
                    <span class="text-gray-500">Offline</span>
                @endif
            </td>
            <td class="p-3 flex gap-2 justify-end">
                @unless ($agent->revoked_at)
                    <form method="POST" action="{{ route('agents.rotate', $agent) }}"
                          onsubmit="return confirm('Make a new token? The old one stops working now, so update the agent\'s config.')">
                        @csrf @method('PATCH')
                        <x-secondary-button type="submit">Rotate token</x-secondary-button>
                    </form>
                    <form method="POST" action="{{ route('agents.revoke', $agent) }}">
                        @csrf @method('PATCH')
                        <x-secondary-button type="submit">Revoke</x-secondary-button>
                    </form>
                @endunless
                <form method="POST" action="{{ route('agents.destroy', $agent) }}"
                      onsubmit="return confirm('Delete this agent and all its scripts, schedules and runs?')">
                    @csrf @method('DELETE')
                    <x-danger-button>Delete</x-danger-button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="3" class="p-3 text-gray-500">No agents yet.</td></tr>
    @endforelse
    </tbody>
</table>
