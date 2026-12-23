@props(['href', 'current' => false])

{{-- One choice in a row of filters. --}}
<a href="{{ $href }}" @if ($current) aria-current="true" @endif {{ $attributes->class([
    'inline-flex min-h-11 items-center rounded-full px-4 font-semibold',
    'bg-ink text-white' => $current,
    'bg-soft text-ink hover:bg-brand-tint' => ! $current,
]) }}>{{ $slot }}</a>
