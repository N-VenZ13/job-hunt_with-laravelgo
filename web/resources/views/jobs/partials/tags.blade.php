{{-- Detected by the fetcher from the title and description; may miss or misread a name. --}}
@if ($job->tags->isNotEmpty())
    <ul class="mt-2 flex flex-wrap gap-1.5 text-xs" aria-label="Teknologi">
        @foreach ($job->tags as $tag)
            <li class="rounded bg-slate-100 px-1.5 py-0.5 text-slate-600">{{ $tag->name }}</li>
        @endforeach
    </ul>
@endif
