{{-- The main list with its pages. Expects $jobs and $search. --}}
@if ($jobs->isEmpty())
    <div class="rounded-2xl bg-soft p-8">
        <p>Belum ada lowongan yang cocok. Coba kata kunci lain atau kurangi filter.</p>
        @if (isset($search->filters['q']) && ! $search->searchesDescriptions())
            <a href="{{ $search->url(['in_description' => 1]) }}"
               class="mt-2 inline-flex min-h-11 items-center font-semibold text-brand underline">Cari "{{ $search->filters['q'] }}" juga di deskripsi</a>
        @endif
    </div>
@else
    <ul>
        @foreach ($jobs as $job)
            @include('jobs.partials.row')
        @endforeach
    </ul>
    @include('jobs.partials.pagination', ['paginator' => $jobs])
@endif
