@props(['title', 'text', 'id', 'download' => null, 'tone' => 'text-gray-100'])
@php($lines = $text === null || $text === '' ? [] : explode("\n", rtrim($text, "\n")))
<section aria-labelledby="{{ $id }}-title" class="bg-white shadow sm:rounded-lg p-6" x-data="{ wrap: true }">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h3 id="{{ $id }}-title" class="font-semibold">
            {{ $title }} <span class="text-sm font-normal text-gray-500">({{ count($lines) }} {{ Str::plural('line', count($lines)) }})</span>
        </h3>
        @if ($lines)
            <div class="flex items-center gap-3 text-sm">
                <button type="button" class="text-indigo-600 underline" @click="wrap = !wrap" :aria-pressed="wrap.toString()" aria-pressed="true">Wrap lines</button>
                <a href="#{{ $id }}-end" class="text-indigo-600 underline">Jump to end</a>
                @if ($download)
                    <a href="{{ $download }}" class="text-indigo-600 underline">Download</a>
                @endif
            </div>
        @endif
    </div>

    @if ($lines)
        <div id="{{ $id }}" tabindex="0" role="region" aria-label="{{ $title }} output"
             class="bg-gray-900 {{ $tone }} rounded text-sm font-mono max-h-[32rem] overflow-auto focus:outline-none focus:ring-2 focus:ring-indigo-500">
            <ol class="py-3 min-w-max" :class="wrap && 'min-w-0'">
                @foreach ($lines as $i => $line)
                    <li class="flex hover:bg-gray-800">
                        <span class="select-none shrink-0 w-14 pr-3 text-right text-gray-500" aria-hidden="true">{{ $i + 1 }}</span>
                        <span class="pr-4" :class="wrap ? 'whitespace-pre-wrap break-all' : 'whitespace-pre'">{{ $line === '' ? ' ' : $line }}</span>
                    </li>
                @endforeach
            </ol>
            <span id="{{ $id }}-end"></span>
        </div>
    @else
        <p class="text-gray-500 text-sm">(empty)</p>
    @endif
</section>
