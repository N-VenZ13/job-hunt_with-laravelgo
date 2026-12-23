@if ($paginator->hasPages())
    @php($link = 'inline-flex min-h-11 items-center font-semibold')
    <nav class="flex items-center justify-between gap-4 border-t border-line pt-4" aria-label="Navigasi halaman">
        @if ($paginator->onFirstPage())
            <span class="{{ $link }} text-mute">&larr; Sebelumnya</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }} text-brand hover:underline">&larr; Sebelumnya</a>
        @endif

        <span class="text-center text-mute">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }} text-brand hover:underline">Berikutnya &rarr;</a>
        @else
            <span class="{{ $link }} text-mute">Berikutnya &rarr;</span>
        @endif
    </nav>
@endif
