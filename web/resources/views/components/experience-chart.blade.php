@props(['search', 'counts', 'years'])

{{-- One square per listing, stacked by the years it asks for. Each column is a
     link, so choosing works without JavaScript and every choice has a URL. --}}
@php
    $columns = array_diff_key($counts, [\App\Queries\JobSearch::UNKNOWN_YEARS => 0]);
    // With more listings one square stands for several, so the chart keeps its height.
    $perSquare = max(1, (int) ceil(max($columns) / 36));
@endphp
@if (array_sum($columns) > 0)
<div {{ $attributes }}>
    <ol class="flex items-end gap-1.5" aria-label="Pengalaman yang diminta">
        @foreach ($columns as $year => $listings)
            @php
                $label = $year === \App\Queries\JobSearch::MAX_YEARS ? "{$year}+" : $year;
                $reachable = $years !== null && $year <= $years;
            @endphp
            <li class="min-w-0 flex-1">
                <a href="{{ $search->url(['experience' => $year]) }}" @if ($year === $years) aria-current="true" @endif
                   aria-label="{{ $label }} tahun, {{ $listings }} lowongan" class="group flex flex-col items-center gap-2 rounded-lg text-center font-bold">
                    <span class="text-[0.8125rem] sm:text-base {{ $reachable ? 'text-sun' : 'text-brand-tint' }}">{{ number_format($listings, 0, ',', '.') }}</span>
                    <span class="flex w-full max-w-13 flex-wrap-reverse gap-[3px] sm:gap-1" aria-hidden="true">
                        @for ($i = 0; $i < ceil($listings / $perSquare); $i++)
                            <span class="aspect-square w-[calc((100%-6px)/3)] rounded-[2px] sm:w-[calc((100%-8px)/3)] sm:rounded-[3px] {{ $reachable ? 'bg-sun' : 'bg-white/25 group-hover:bg-white/45' }}"></span>
                        @endfor
                    </span>
                    <span class="w-full border-t-2 border-white/45 pt-2">
                        <span class="inline-grid h-9 min-w-8 place-items-center rounded-full px-1 sm:h-10 sm:min-w-11 sm:text-lg {{ $year === $years ? 'bg-sun text-ink' : 'group-hover:bg-white/20' }}">{{ $label }}</span>
                    </span>
                </a>
            </li>
        @endforeach
    </ol>
    <p class="mt-3 text-[0.9375rem] text-brand-tint">
        {{ $perSquare === 1 ? 'Satu kotak, satu lowongan.' : "Satu kotak, {$perSquare} lowongan." }} Pilih tahun pengalamanmu.
    </p>
</div>
@endif
