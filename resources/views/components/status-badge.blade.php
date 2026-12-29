@props(['status'])
<span {{ $attributes->merge(['class' => 'inline-block px-2 py-0.5 rounded text-sm font-medium '.(\App\Models\Run::STATUS_COLOURS[$status] ?? 'bg-gray-100 text-gray-700')]) }}>{{ $status }}</span>
