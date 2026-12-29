<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Overview</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6" data-live="dashboard" data-live-label="Overview">
        @include('dashboard._content')
    </div>
</x-app-layout>
