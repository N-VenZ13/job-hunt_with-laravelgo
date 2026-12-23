{{-- One listing. Expects $job, and $search for tag links that keep the other filters.
     Optional $hideExperience, for groups that already say it. --}}
<li class="flex flex-col gap-2 border-t border-line py-4 sm:flex-row sm:justify-between sm:gap-8">
    <div class="min-w-0">
        <a href="{{ route('jobs.show', $job) }}" class="text-lg font-bold leading-snug tracking-tight hover:text-brand hover:underline sm:text-[1.3125rem]">{{ $job->title }}</a>
        <p class="mt-1 text-mute">{{ $job->company }}, {{ $job->location ?? 'lokasi tidak disebutkan' }}</p>
        <div class="mt-2">@include('jobs.partials.badges')</div>
        @include('jobs.partials.tags')
    </div>
    <div class="flex shrink-0 flex-wrap items-center gap-x-3 text-[0.9375rem] text-mute sm:block sm:text-right">
        <time datetime="{{ $job->published_at->toIso8601String() }}"
              title="{{ $job->published_at->timezone(config('app.display_timezone'))->translatedFormat('j F Y H:i T') }}">
            {{ $job->published_at->diffForHumans() }}
        </time>
        @foreach ($job->distinctSources() as $source)
            <div>via <a href="{{ $source->pivot->url }}" target="_blank" rel="noopener" class="text-brand hover:underline">{{ $source->name }}</a></div>
        @endforeach
        {{-- Guarded by @auth: for guests the relation is not loaded and would run one query per row. --}}
        @auth
            <div class="ml-auto sm:mt-1">
                @if ($tracked = $job->applications->first())
                    <a href="{{ route('applications.index') }}" title="Di tracker kamu">
                        @include('applications.partials.status-badge', ['status' => $tracked->status])
                    </a>
                @else
                    <form method="POST" action="{{ route('applications.store') }}">
                        @csrf
                        <input type="hidden" name="job_listing_id" value="{{ $job->id }}">
                        <button type="submit" class="min-h-11 font-semibold text-brand hover:underline sm:min-h-0">+ Simpan</button>
                    </form>
                @endif
            </div>
        @endauth
    </div>
</li>
