<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Overview</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
        <section aria-labelledby="last-24h">
            <h3 id="last-24h" class="font-semibold text-gray-700 mb-2">Runs in the last 24 hours</h3>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                @foreach ($counts as $status => $total)
                    <a href="{{ route('runs.index', ['status' => $status, 'from' => now()->subDay()->toDateString()]) }}"
                       class="bg-white shadow sm:rounded-lg p-4 block hover:ring-2 hover:ring-indigo-300 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <x-status-badge :status="$status" />
                        <div class="mt-2 text-2xl font-semibold {{ $total > 0 && in_array($status, ['failed', 'timeout', 'missed']) ? 'text-red-700' : 'text-gray-900' }}">{{ $total }}</div>
                    </a>
                @endforeach
            </div>
        </section>

        <div class="grid lg:grid-cols-2 gap-6">
            <section aria-labelledby="failures" class="bg-white shadow sm:rounded-lg">
                <h3 id="failures" class="font-semibold text-gray-700 p-4 border-b">Recent failures</h3>
                <ul>
                    @forelse ($failures as $run)
                        <li class="border-b last:border-0">
                            <a href="{{ route('runs.show', $run) }}" class="flex items-center justify-between gap-3 p-3 hover:bg-gray-50 focus:outline-none focus:bg-indigo-50">
                                <span>
                                    <span class="font-medium">{{ $run->script->name }}</span>
                                    <span class="text-gray-500 text-sm">on {{ $run->script->agent->name }}</span>
                                </span>
                                <span class="flex items-center gap-2 text-sm text-gray-500">
                                    {{ ($run->finished_at ?? $run->created_at)->diffForHumans() }}
                                    <x-status-badge :status="$run->status" />
                                </span>
                            </a>
                        </li>
                    @empty
                        <li class="p-3 text-gray-500">No failures. 🎉</li>
                    @endforelse
                </ul>
            </section>

            <div class="space-y-6">
                <section aria-labelledby="agents" class="bg-white shadow sm:rounded-lg">
                    <h3 id="agents" class="font-semibold text-gray-700 p-4 border-b">Agents</h3>
                    <ul>
                        @forelse ($agents as $agent)
                            <li class="flex items-center justify-between p-3 border-b last:border-0">
                                <span class="font-medium">{{ $agent->name }}</span>
                                <span class="text-sm">
                                    @if ($agent->revoked_at)
                                        <span class="text-red-600">Revoked</span>
                                    @elseif ($agent->isOnline())
                                        <span class="text-green-700">● Online</span>
                                    @else
                                        <span class="text-gray-500">○ Offline{{ $agent->last_seen_at ? ', seen '.$agent->last_seen_at->diffForHumans() : ', never seen' }}</span>
                                    @endif
                                </span>
                            </li>
                        @empty
                            <li class="p-3 text-gray-500">No agents yet. <a href="{{ route('agents.create') }}" class="text-indigo-600 underline">Create one</a>.</li>
                        @endforelse
                    </ul>
                </section>

                <section aria-labelledby="upcoming" class="bg-white shadow sm:rounded-lg">
                    <h3 id="upcoming" class="font-semibold text-gray-700 p-4 border-b">Next scheduled runs</h3>
                    <ul>
                        @forelse ($upcoming as $schedule)
                            <li class="flex items-center justify-between p-3 border-b last:border-0">
                                <span><span class="font-medium">{{ $schedule->script->name }}</span>
                                    <span class="text-gray-500 text-sm">on {{ $schedule->script->agent->name }}</span></span>
                                <span class="text-sm text-gray-600" title="{{ $schedule->next_run_at->setTimezone($schedule->timezone)->format('Y-m-d H:i T') }}">
                                    {{ $schedule->next_run_at->diffForHumans() }}
                                </span>
                            </li>
                        @empty
                            <li class="p-3 text-gray-500">Nothing scheduled.</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
