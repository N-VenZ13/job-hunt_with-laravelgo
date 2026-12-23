@if ($paginator->hasPages())
    <nav class="mt-6 flex items-center justify-between text-sm" aria-label="Navigasi halaman">
        @if ($paginator->onFirstPage())
            <span class="text-mute">&larr; Sebelumnya</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="font-medium text-brand hover:underline">&larr; Sebelumnya</a>
        @endif

        <span class="text-mute">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="font-medium text-brand hover:underline">Berikutnya &rarr;</a>
        @else
            <span class="text-mute">Berikutnya &rarr;</span>
        @endif
    </nav>
@endif
