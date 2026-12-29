<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Runs</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <form method="GET" action="{{ route('runs.index') }}" class="bg-white shadow sm:rounded-lg p-4 flex flex-wrap items-end gap-4">
            <div>
                <x-input-label for="agent" value="Agent" />
                <select id="agent" name="agent" class="mt-1 border-gray-300 rounded-md shadow-sm">
                    <option value="">All agents</option>
                    @foreach ($agents as $agent)
                        <option value="{{ $agent->id }}" @selected(($filters['agent'] ?? null) == $agent->id)>{{ $agent->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="script" value="Script" />
                <select id="script" name="script" class="mt-1 border-gray-300 rounded-md shadow-sm">
                    <option value="">All scripts</option>
                    @foreach ($scripts as $script)
                        <option value="{{ $script->id }}" @selected(($filters['script'] ?? null) == $script->id)>{{ $script->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="status" value="Status" />
                <select id="status" name="status" class="mt-1 border-gray-300 rounded-md shadow-sm">
                    <option value="">Any status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="from" value="From (UTC)" />
                <x-text-input id="from" name="from" type="date" class="mt-1" :value="$filters['from'] ?? ''" />
            </div>
            <div>
                <x-input-label for="to" value="To (UTC)" />
                <x-text-input id="to" name="to" type="date" class="mt-1" :value="$filters['to'] ?? ''" />
                <x-input-error :messages="$errors->get('to')" class="mt-1" />
            </div>
            <div class="flex gap-2">
                <x-primary-button>Filter</x-primary-button>
                @if (array_filter($filters))
                    <a href="{{ route('runs.index') }}" class="self-center text-indigo-600 underline">Clear</a>
                @endif
            </div>
        </form>

        <div class="bg-white shadow sm:rounded-lg" data-live="runs-table" data-live-label="Runs list" data-live-url="{{ request()->fullUrl() }}">
            @include('runs._table')
        </div>

        {{ $runs->links() }}
    </div>
</x-app-layout>
