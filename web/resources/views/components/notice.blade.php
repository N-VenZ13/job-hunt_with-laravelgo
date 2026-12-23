@props(['tone' => 'success'])

<div {{ $attributes->class(['mb-6 rounded-xl px-4 py-3', match ($tone) {
    'success' => 'bg-emerald-50 text-emerald-800',
    'warning' => 'bg-amber-50 text-amber-900',
    'error' => 'bg-red-50 text-red-700',
}]) }}>{{ $slot }}</div>
