{{-- One row of a bar chart, inside a <ul class="grid grid-cols-[minmax(5rem,auto)_minmax(3rem,1fr)_auto] ...">.
     Rows use the list's columns (subgrid), so every bar track has the same
     length whatever the width of the numbers next to it.
     Expects $label, $value, $max and optionally $detail and $href. --}}
@php($percent = $max > 0 ? round($value / $max * 100) : 0)
<li class="col-span-3 grid grid-cols-subgrid items-center text-sm">
    <span class="max-w-44 truncate text-slate-700" title="{{ $label }}">
        @isset($href)
            <a href="{{ $href }}" class="text-sky-700 hover:underline">{{ $label }}</a>
        @else
            {{ $label }}
        @endisset
    </span>
    <span class="h-2.5 rounded-full bg-slate-100" aria-hidden="true">
        <span class="block h-2.5 rounded-full bg-sky-500" style="width: {{ $percent }}%"></span>
    </span>
    {{-- May wrap on phones so the label keeps its room. --}}
    <span class="text-right tabular-nums text-slate-600 sm:whitespace-nowrap">{{ $detail ?? $value }}</span>
</li>
