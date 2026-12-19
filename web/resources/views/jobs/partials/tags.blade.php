{{-- Detected by the fetcher from the title and description; may miss or misread a name.
     On the job list $filters is set, so a click narrows the current search down. --}}
@if ($job->tags->isNotEmpty())
    <ul class="mt-2 flex flex-wrap gap-1.5 text-xs" aria-label="Teknologi">
        @foreach ($job->tags as $tag)
            <li>
                <a href="{{ route('jobs.index', [...array_filter($filters ?? []), 'tag' => $tag->slug]) }}" @class([
                    'block rounded px-1.5 py-0.5',
                    'bg-sky-600 text-white' => ($filters['tag'] ?? null) === $tag->slug,
                    'bg-slate-100 text-slate-600 hover:bg-slate-200' => ($filters['tag'] ?? null) !== $tag->slug,
                ])>{{ $tag->name }}</a>
            </li>
        @endforeach
    </ul>
@endif
