@props(['href'])

<a href="{{ $href }}" @if (url()->current() === $href) aria-current="page" @endif
   {{ $attributes->class('flex min-h-11 items-center font-semibold decoration-2 underline-offset-8 hover:underline aria-[current=page]:underline') }}>{{ $slot }}</a>
