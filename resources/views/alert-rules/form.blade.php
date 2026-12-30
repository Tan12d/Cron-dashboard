<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">
            {{ $rule->exists ? 'Edit alert rule' : 'New alert rule' }}
        </h2>
    </x-slot>

    <div class="py-12 max-w-xl mx-auto sm:px-6 lg:px-8">
        <form method="POST"
              action="{{ $rule->exists ? route('alert-rules.update', $rule) : route('alert-rules.store') }}"
              class="bg-white p-6 shadow sm:rounded-lg space-y-4">
            @csrf
            @if ($rule->exists) @method('PUT') @endif

            <div>
                <x-input-label for="script_id" value="Script" />
                <select id="script_id" name="script_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>
                    <option value="">Choose a script</option>
                    @foreach ($scripts as $script)
                        <option value="{{ $script->id }}" @selected(old('script_id', $rule->script_id) == $script->id)>{{ $script->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('script_id')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="channel" value="Channel" />
                <select id="channel" name="channel" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>
                    @foreach (\App\Models\AlertRule::CHANNELS as $value => $label)
                        <option value="{{ $value }}" @selected(old('channel', $rule->channel) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-sm text-gray-500">Email goes to your account address. Slack uses the webhook set in <code>SLACK_ALERT_WEBHOOK_URL</code>.</p>
                <x-input-error :messages="$errors->get('channel')" class="mt-2" />
            </div>

            <fieldset class="space-y-2">
                <legend class="font-medium text-sm text-gray-700">Notify on</legend>
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="on_fail" value="1" class="rounded border-gray-300" @checked(old('on_fail', $rule->exists ? $rule->on_fail : true))>
                    Failure or timeout
                </label>
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="on_missed" value="1" class="rounded border-gray-300" @checked(old('on_missed', $rule->exists ? $rule->on_missed : true))>
                    Missed run
                </label>
            </fieldset>

            <div class="flex gap-2">
                <x-primary-button>{{ $rule->exists ? 'Save' : 'Create' }}</x-primary-button>
                <a href="{{ route('alert-rules.index') }}"><x-secondary-button type="button">Cancel</x-secondary-button></a>
            </div>
        </form>
    </div>
</x-app-layout>
