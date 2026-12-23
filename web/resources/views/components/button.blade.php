@props(['href' => null, 'variant' => 'primary'])

{{-- A link when it goes somewhere, a submit button otherwise. --}}
@php
    $classes = 'inline-flex min-h-12 items-center justify-center rounded-full px-6 text-center font-semibold '.match ($variant) {
        'primary' => 'bg-brand text-white hover:bg-brand-dark',
        'outline' => 'border-[1.5px] border-ink bg-white text-ink hover:bg-ink hover:text-white',
        'on-brand' => 'bg-white text-brand hover:bg-soft',
    };
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="submit" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
