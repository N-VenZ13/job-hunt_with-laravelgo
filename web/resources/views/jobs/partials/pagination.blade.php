@if ($paginator->hasPages())
    <nav class="mt-6 flex items-center justify-between text-sm" aria-label="Navigasi halaman">
        @if ($paginator->onFirstPage())
            <span class="text-slate-400">&larr; Sebelumnya</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="font-medium text-sky-700 hover:underline">&larr; Sebelumnya</a>
        @endif

        <span class="text-slate-500">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="font-medium text-sky-700 hover:underline">Berikutnya &rarr;</a>
        @else
            <span class="text-slate-400">Berikutnya &rarr;</span>
        @endif
    </nav>
@endif
