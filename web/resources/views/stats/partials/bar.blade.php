{{-- One row of a bar chart, inside a <ul class="grid grid-cols-[...] ...">.
     Rows use the list's columns (subgrid), so every bar track has the same
     length whatever the width of the numbers next to it.
     Expects $label, $value, $max and optionally $unit, $extra, $href and $first (yellow bar). --}}
@php($percent = $max > 0 ? round($value / $max * 100) : 0)
<li class="col-span-3 grid min-h-10 grid-cols-subgrid items-center">
    <span class="max-w-44 truncate font-semibold" title="{{ $label }}">
        @isset($href)
            <a href="{{ $href }}" class="inline-flex min-h-10 items-center text-brand hover:underline">{{ $label }}</a>
        @else
            {{ $label }}
        @endisset
    </span>
    <span class="h-5 rounded-[3px] bg-soft" aria-hidden="true">
        <span class="block h-5 rounded-[3px] {{ ($first ?? false) ? 'bg-sun' : 'bg-brand' }}" style="width: {{ $percent }}%"></span>
    </span>
    <span class="whitespace-nowrap text-right text-[0.9375rem] tabular-nums text-mute">
        {{-- Left out on phones, where it would squeeze the bars. --}}
        @isset($extra)<span class="hidden sm:inline">{{ $extra }} · </span>@endisset{{ $value }}@isset($unit) {{ $unit }}@endisset
    </span>
</li>
