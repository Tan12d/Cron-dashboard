<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Scripts</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <a href="{{ route('scripts.create') }}" class="inline-block"><x-primary-button>New script</x-primary-button></a>

        <div class="bg-white shadow sm:rounded-lg">
            <table class="w-full text-left"><caption class="sr-only">Scripts</caption>
                <thead>
                    <tr class="border-b">
                        <th scope="col" class="p-3">Name</th>
                        <th scope="col" class="p-3">Key</th>
                        <th scope="col" class="p-3">Agent</th>
                        <th scope="col" class="p-3">Timeout</th>
                        <th scope="col" class="p-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($scripts as $script)
                    <tr class="border-b">
                        <td class="p-3">{{ $script->name }}</td>
                        <td class="p-3"><code>{{ $script->script_key }}</code></td>
                        <td class="p-3">{{ $script->agent->name }}</td>
                        <td class="p-3">{{ $script->timeout }}s</td>
                        <td class="p-3 flex gap-2 justify-end">
                            <a href="{{ route('scripts.edit', $script) }}"><x-secondary-button type="button">Edit</x-secondary-button></a>
                            <form method="POST" action="{{ route('scripts.destroy', $script) }}"
                                  onsubmit="return confirm('Delete this script and its schedules and runs?')">
                                @csrf @method('DELETE')
                                <x-danger-button>Delete</x-danger-button>
                            </form>
                            <form method="POST" action="{{ route('scripts.run', $script) }}">
                                @csrf
                                <x-primary-button>Run now</x-primary-button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-3 text-gray-500">No scripts yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>