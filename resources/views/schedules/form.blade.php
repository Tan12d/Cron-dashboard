<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">{{ $schedule->exists ? 'Edit schedule' : 'New schedule' }}</h2>
    </x-slot>

    <div class="py-12 max-w-xl mx-auto sm:px-6 lg:px-8">
        <form method="POST"
              action="{{ $schedule->exists ? route('schedules.update', $schedule) : route('schedules.store') }}"
              class="bg-white p-6 shadow sm:rounded-lg space-y-4">
            @csrf
            @if ($schedule->exists) @method('PUT') @endif

            <div>
                <x-input-label for="script_id" value="Script" />
                <select id="script_id" name="script_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>
                    <option value="">Choose a script</option>
                    @foreach ($scripts as $script)
                        <option value="{{ $script->id }}" @selected(old('script_id', $schedule->script_id) == $script->id)>{{ $script->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('script_id')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="cron_expression" value="Cron expression" />
                <x-text-input id="cron_expression" name="cron_expression" class="mt-1 block w-full font-mono"
                              :value="old('cron_expression', $schedule->cron_expression)" placeholder="0 2 * * *" required />
                <p class="mt-1 text-sm text-gray-500">minute hour day month weekday, e.g. <code>*/15 * * * *</code> = every 15 minutes</p>
                <x-input-error :messages="$errors->get('cron_expression')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="timezone" value="Timezone" />
                <x-text-input id="timezone" name="timezone" class="mt-1 block w-full"
                              :value="old('timezone', $schedule->timezone ?? 'Asia/Kolkata')" required />
                <x-input-error :messages="$errors->get('timezone')" class="mt-2" />
            </div>

            <label class="flex items-center gap-2">
                <input type="checkbox" name="enabled" value="1" class="rounded border-gray-300"
                       @checked(old('enabled', $schedule->exists ? $schedule->enabled : true))>
                Enabled
            </label>

            <div class="flex gap-2">
                <x-primary-button>{{ $schedule->exists ? 'Save' : 'Create' }}</x-primary-button>
                <a href="{{ route('schedules.index') }}"><x-secondary-button type="button">Cancel</x-secondary-button></a>
            </div>
        </form>
    </div>
</x-app-layout>