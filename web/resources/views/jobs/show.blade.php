@extends('layouts.app')

@section('title', $job->title)

@section('content')
    <a href="{{ route('jobs.index') }}" class="text-sm text-sky-700 hover:underline">&larr; Semua lowongan</a>

    <article class="mt-4 rounded-lg border border-slate-200 bg-white p-6">
        @if ($job->closed_at)
            <p class="mb-4 rounded-md bg-slate-100 px-4 py-3 text-sm text-slate-700">
                Lowongan ini sudah tidak tercantum di sumbernya sejak
                {{ $job->closed_at->timezone(config('app.display_timezone'))->translatedFormat('j F Y') }}.
            </p>
        @endif

        <h1 class="text-2xl font-bold text-slate-900">{{ $job->title }}</h1>
        <p class="mt-1 text-slate-600">
            {{ $job->company }}
            <span class="text-slate-400">·</span>
            {{ $job->location ?? 'Lokasi tidak disebutkan' }}
        </p>

        <div class="mt-3">@include('jobs.partials.badges')</div>

        <p class="mt-3 text-sm text-slate-500">
            Dipublikasikan {{ $job->published_at->timezone(config('app.display_timezone'))->translatedFormat('j F Y, H:i T') }}
            ({{ $job->published_at->diffForHumans() }})
        </p>

        <div class="mt-5 flex flex-wrap gap-3">
            @foreach ($job->distinctSources() as $source)
                <a href="{{ $source->pivot->url }}" target="_blank" rel="noopener"
                   class="rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700">
                    Lamar di {{ $source->name }} &nearr;
                </a>
            @endforeach
        </div>

        @if ($job->description)
            <h2 class="mt-8 text-sm font-semibold uppercase tracking-wide text-slate-500">Deskripsi</h2>
            {{-- Plain text from the fetcher, escaped by {{ }}; line breaks kept with pre-line. --}}
            @if ($job->showsFullDescription())
                <div class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ $job->description }}</div>
            @else
                <div class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ $job->description_excerpt }}</div>
                @if ($source = $job->distinctSources()->first())
                    <p class="mt-3 text-sm">
                        <a href="{{ $source->pivot->url }}" target="_blank" rel="noopener" class="font-medium text-sky-700 hover:underline">
                            Baca deskripsi lengkap di halaman {{ $source->name }} &nearr;
                        </a>
                    </p>
                @endif
            @endif
        @endif

        <p class="mt-8 border-t border-slate-100 pt-4 text-xs text-slate-500">
            Sumber:
            @foreach ($job->distinctSources() as $source)
                <a href="{{ $source->pivot->url }}" target="_blank" rel="noopener" class="text-sky-700 hover:underline">{{ $source->name }}</a>@if (! $loop->last), @endif
            @endforeach
        </p>
    </article>
@endsection
