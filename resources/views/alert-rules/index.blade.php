<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Alerts</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <a href="{{ route('alert-rules.create') }}" class="inline-block"><x-primary-button>New alert rule</x-primary-button></a>

        <div class="bg-white shadow sm:rounded-lg">
            <table class="w-full text-left"><caption class="sr-only">Alert rules</caption>
                <thead>
                    <tr class="border-b">
                        <th scope="col" class="p-3">Script</th>
                        <th scope="col" class="p-3">Agent</th>
                        <th scope="col" class="p-3">Channel</th>
                        <th scope="col" class="p-3">Notify on</th>
                        <th scope="col" class="p-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($rules as $rule)
                    <tr class="border-b">
                        <td class="p-3">{{ $rule->script->name }}</td>
                        <td class="p-3">{{ $rule->script->agent->name }}</td>
                        <td class="p-3">{{ \App\Models\AlertRule::CHANNELS[$rule->channel] ?? $rule->channel }}</td>
                        <td class="p-3">{{ collect(['failure or timeout' => $rule->on_fail, 'missed run' => $rule->on_missed])->filter()->keys()->join(', ') ?: 'nothing' }}</td>
                        <td class="p-3 flex gap-2 justify-end">
                            <a href="{{ route('alert-rules.edit', $rule) }}"><x-secondary-button type="button">Edit</x-secondary-button></a>
                            <form method="POST" action="{{ route('alert-rules.destroy', $rule) }}"
                                  onsubmit="return confirm('Delete this alert rule?')">
                                @csrf @method('DELETE')
                                <x-danger-button>Delete</x-danger-button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-3 text-gray-500">No alert rules yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
