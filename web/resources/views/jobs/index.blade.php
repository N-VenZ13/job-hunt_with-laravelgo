@extends('layouts.app')

@section('content')
    <form method="GET" action="{{ route('jobs.index') }}" class="grid gap-3 rounded-lg border border-line bg-white p-4 sm:grid-cols-6">
        <div class="sm:col-span-3">
            <label for="q" class="block text-xs font-medium text-mute">Kata kunci</label>
            <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100"
                   placeholder="Judul atau perusahaan, misalnya Backend"
                   class="mt-1 w-full rounded-md border border-edge px-3 py-2 text-sm focus:border-brand focus:outline-none">
            <label class="mt-2 flex items-center gap-2 text-xs text-mute">
                <input type="checkbox" name="in_description" value="1" class="rounded border-edge"
                       @checked($filters['in_description'] ?? false)>
                Cari juga di deskripsi
            </label>
        </div>
        <div class="sm:col-span-3">
            <label for="location" class="block text-xs font-medium text-mute">Lokasi</label>
            <input id="location" name="location" type="text" value="{{ $filters['location'] ?? '' }}" maxlength="100"
                   placeholder="Kota atau negara, misalnya Palembang"
                   class="mt-1 w-full rounded-md border border-edge px-3 py-2 text-sm focus:border-brand focus:outline-none">
        </div>
        <div class="sm:col-span-2">
            <label for="remote" class="block text-xs font-medium text-mute">Tipe kerja</label>
            <select id="remote" name="remote" class="mt-1 w-full rounded-md border border-edge bg-white px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach (\App\Models\JobListing::REMOTE_TYPES as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['remote'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label for="level" class="block text-xs font-medium text-mute">Level</label>
            <select id="level" name="level" class="mt-1 w-full rounded-md border border-edge bg-white px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach (\App\Models\JobListing::LEVELS as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['level'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label for="tag" class="block text-xs font-medium text-mute">Teknologi</label>
            <select id="tag" name="tag" class="mt-1 w-full rounded-md border border-edge bg-white px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach ($tags as $tag)
                    <option value="{{ $tag->slug }}" @selected(($filters['tag'] ?? null) === $tag->slug)>{{ $tag->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end gap-2 sm:col-span-6 sm:justify-end">
            <button type="submit" class="w-full rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark sm:w-40">Cari</button>
            @if (array_filter($filters))
                <a href="{{ route('jobs.index') }}" class="whitespace-nowrap px-2 py-2 text-sm text-mute hover:underline">Reset</a>
            @endif
        </div>
    </form>

    @if (session('status'))
        <p class="mt-4 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <p class="mt-4 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Beberapa filter di tautan tidak valid, jadi semua lowongan ditampilkan.
        </p>
    @endif

    <div class="mt-6 flex items-center justify-between gap-4 text-sm">
        <p class="whitespace-nowrap text-mute">{{ number_format($jobs->total(), 0, ',', '.') }} lowongan</p>
        @if ($inDescription)
            {{-- Alerts search title and company only; saving here would silently drop the choice. --}}
            <p class="text-right text-xs text-mute">Pencarian di deskripsi tidak bisa disimpan sebagai alert.</p>
        @elseif (array_filter(Arr::except($filters, 'in_description')))
            {{-- Guests are sent to login first and come back to this form afterwards. --}}
            <a href="{{ route('alerts.create', array_filter([
                    'keyword' => $filters['q'] ?? null,
                    'location' => $filters['location'] ?? null,
                    'remote_type' => $filters['remote'] ?? null,
                    'level' => $filters['level'] ?? null,
                    'tag_id' => $tags->firstWhere('slug', $filters['tag'] ?? null)?->id,
                ])) }}" class="font-medium text-brand hover:underline">Simpan pencarian ini sebagai alert</a>
        @endif
    </div>

    @if ($jobs->isEmpty())
        <div class="mt-3 rounded-lg border border-dashed border-edge bg-white p-8 text-center text-sm text-mute">
            Belum ada lowongan yang cocok. Coba kata kunci lain atau kurangi filter.
            @if (filled($filters['q'] ?? null) && ! $inDescription)
                <a href="{{ route('jobs.index', [...array_filter($filters), 'in_description' => 1]) }}"
                   class="mt-2 block font-medium text-brand hover:underline">Cari "{{ $filters['q'] }}" juga di deskripsi</a>
            @endif
        </div>
    @else
        <ul class="mt-3 divide-y divide-line rounded-lg border border-line bg-white">
            @foreach ($jobs as $job)
                <li class="flex flex-col gap-2 p-4 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <a href="{{ route('jobs.show', $job) }}" class="font-semibold text-ink hover:text-brand hover:underline">{{ $job->title }}</a>
                        <p class="mt-0.5 text-sm text-mute">
                            {{ $job->company }}
                            <span class="text-mute">·</span>
                            {{ $job->location ?? 'Lokasi tidak disebutkan' }}
                        </p>
                        <div class="mt-2">@include('jobs.partials.badges')</div>
                        @include('jobs.partials.tags')
                    </div>
                    <div class="shrink-0 text-xs text-mute sm:text-right">
                        <time datetime="{{ $job->published_at->toIso8601String() }}"
                              title="{{ $job->published_at->timezone(config('app.display_timezone'))->translatedFormat('j F Y H:i T') }}">
                            {{ $job->published_at->diffForHumans() }}
                        </time>
                        @foreach ($job->distinctSources() as $source)
                            <div class="mt-1">via <a href="{{ $source->pivot->url }}" target="_blank" rel="noopener" class="text-brand hover:underline">{{ $source->name }}</a></div>
                        @endforeach
                        {{-- Guarded by @auth: for guests the relation is not loaded and would run one query per row. --}}
                        @auth
                            <div class="mt-2">
                                @if ($tracked = $job->applications->first())
                                    <a href="{{ route('applications.index') }}" title="Di tracker Anda">
                                        @include('applications.partials.status-badge', ['status' => $tracked->status])
                                    </a>
                                @else
                                    <form method="POST" action="{{ route('applications.store') }}">
                                        @csrf
                                        <input type="hidden" name="job_listing_id" value="{{ $job->id }}">
                                        <button type="submit" class="text-brand hover:underline">+ Simpan</button>
                                    </form>
                                @endif
                            </div>
                        @endauth
                    </div>
                </li>
            @endforeach
        </ul>

        @include('jobs.partials.pagination', ['paginator' => $jobs])
    @endif
@endsection
