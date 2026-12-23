{{-- The zero is the brand: years of experience a first job should ask for. --}}
<a href="{{ route('jobs.index') }}" {{ $attributes->class('flex items-center gap-2 text-xl font-extrabold tracking-tight') }}>
    <svg viewBox="0 0 100 100" class="size-8 flex-none text-sun" aria-hidden="true">
        <ellipse cx="50" cy="50" rx="33" ry="41" fill="none" stroke="currentColor" stroke-width="18" />
    </svg>
    {{ config('app.name') }}
</a>
