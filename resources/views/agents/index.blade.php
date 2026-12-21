<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Agents</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
        @if (session('token'))
            <div class="p-4 bg-yellow-100 border border-yellow-300 rounded">
                <p class="font-semibold">Copy this token now. It won't be shown again.</p>
                <code class="block mt-2 break-all">{{ session('token') }}</code>
            </div>
        @endif

        <a href="{{ route('agents.create') }}" class="inline-block"><x-primary-button>New agent</x-primary-button></a>

        <div class="bg-white shadow sm:rounded-lg">
            <table class="w-full text-left">
                <thead><tr class="border-b"><th class="p-3">Name</th><th class="p-3">Status</th><th class="p-3"></th></tr></thead>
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
        </div>
    </div>
</x-app-layout>