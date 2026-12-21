<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">
            {{ $script->exists ? 'Edit script' : 'New script' }}
        </h2>
    </x-slot>

    <div class="py-12 max-w-xl mx-auto sm:px-6 lg:px-8">
        <form method="POST"
              action="{{ $script->exists ? route('scripts.update', $script) : route('scripts.store') }}"
              class="bg-white p-6 shadow sm:rounded-lg space-y-4">
            @csrf
            @if ($script->exists) @method('PUT') @endif

            <div>
                <x-input-label for="agent_id" value="Agent" />
                <select id="agent_id" name="agent_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>
                    <option value="">Choose an agent</option>
                    @foreach ($agents as $agent)
                        <option value="{{ $agent->id }}" @selected(old('agent_id', $script->agent_id) == $agent->id)>
                            {{ $agent->name }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('agent_id')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="name" value="Name" />
                <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $script->name)" required />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="script_key" value="Script key" />
                <x-text-input id="script_key" name="script_key" class="mt-1 block w-full" :value="old('script_key', $script->script_key)" placeholder="backup.sh" required />
                <p class="mt-1 text-sm text-gray-500">This key must exist in the agent's local allowlist.</p>
                <x-input-error :messages="$errors->get('script_key')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="timeout" value="Timeout (seconds)" />
                <x-text-input id="timeout" name="timeout" type="number" min="1" max="86400" class="mt-1 block w-full" :value="old('timeout', $script->timeout ?? 300)" required />
                <x-input-error :messages="$errors->get('timeout')" class="mt-2" />
            </div>

            <div class="flex gap-2">
                <x-primary-button>{{ $script->exists ? 'Save' : 'Create' }}</x-primary-button>
                <a href="{{ route('scripts.index') }}"><x-secondary-button type="button">Cancel</x-secondary-button></a>
            </div>
        </form>
    </div>
</x-app-layout>