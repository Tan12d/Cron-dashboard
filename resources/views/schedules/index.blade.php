<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Schedules</h2>
    </x-slot>

    <div class="py-12 max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <a href="{{ route('schedules.create') }}" class="inline-block"><x-primary-button>New schedule</x-primary-button></a>

        <div class="bg-white shadow sm:rounded-lg">
            <table class="w-full text-left"><caption class="sr-only">Schedules</caption>
                <thead>
                    <tr class="border-b">
                        <th scope="col" class="p-3">Script</th>
                        <th scope="col" class="p-3">When</th>
                        <th scope="col" class="p-3">Next runs</th>
                        <th scope="col" class="p-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($schedules as $schedule)
                    <tr class="border-b align-top">
                        <td class="p-3">{{ $schedule->script->name }}</td>
                        <td class="p-3">
                            {{ \App\Support\Cron::describe($schedule->cron_expression) }}
                            <div class="text-sm text-gray-500"><code>{{ $schedule->cron_expression }}</code> · {{ $schedule->timezone }}</div>
                        </td>
                        <td class="p-3 text-sm">
                            @if ($schedule->enabled)
                                @foreach (\App\Support\Cron::nextRuns($schedule->cron_expression, $schedule->timezone, now(), 3) as $run)
                                    <div>{{ $run->setTimezone($schedule->timezone)->format('D d M, H:i') }}</div>
                                @endforeach
                            @else
                                <span class="text-gray-500">Disabled</span>
                            @endif
                        </td>
                        <td class="p-3 flex gap-2 justify-end">
                            <a href="{{ route('schedules.edit', $schedule) }}"><x-secondary-button type="button">Edit</x-secondary-button></a>
                            <form method="POST" action="{{ route('schedules.destroy', $schedule) }}"
                                  onsubmit="return confirm('Delete this schedule?')">
                                @csrf @method('DELETE')
                                <x-danger-button>Delete</x-danger-button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="p-3 text-gray-500">No schedules yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>