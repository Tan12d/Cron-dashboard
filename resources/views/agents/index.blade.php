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

        <div class="bg-white shadow sm:rounded-lg" data-live="agents-table" data-live-label="Agents list">
            @include('agents._table')
        </div>
    </div>
</x-app-layout>