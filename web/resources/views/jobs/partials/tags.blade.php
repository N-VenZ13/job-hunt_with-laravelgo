{{-- Detected by the fetcher from the title and description; may miss or misread a name.
     On the job list $search is set, so a click narrows the current search down. --}}
@if ($job->tags->isNotEmpty())
    <ul class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-[0.9375rem]" aria-label="Teknologi">
        @foreach ($job->tags as $tag)
            <li>
                <a href="{{ isset($search) ? $search->url(['tag' => $tag->slug]) : route('jobs.index', ['tag' => $tag->slug]) }}" @class([
                    'font-medium text-brand hover:underline',
                    'font-bold underline' => isset($search) && ($search->filters['tag'] ?? null) === $tag->slug,
                ])>{{ $tag->name }}</a>
            </li>
        @endforeach
    </ul>
@endif
