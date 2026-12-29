<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Run #{{ $run->id }}: {{ $run->script->name }}</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <div class="space-y-4" @unless ($run->isFinished()) data-live="run-detail" data-live-label="Run details" @endunless>
            @include('runs._detail')
        </div>

        <a href="{{ route('runs.index') }}" class="text-indigo-600 underline">← All runs</a>
    </div>
</x-app-layout>