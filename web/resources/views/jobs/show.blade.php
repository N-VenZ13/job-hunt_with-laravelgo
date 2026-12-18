@extends('layouts.app')

@section('title', $job->title)

@section('content')
    <a href="{{ route('jobs.index') }}" class="text-sm text-sky-700 hover:underline">&larr; Semua lowongan</a>

    @if (session('status'))
        <p class="mt-4 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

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
        @include('jobs.partials.tags')

        <p class="mt-3 text-sm text-slate-500">
            Dipublikasikan {{ $job->published_at->timezone(config('app.display_timezone'))->translatedFormat('j F Y, H:i T') }}
            ({{ $job->published_at->diffForHumans() }})
        </p>

        <div class="mt-5 flex flex-wrap gap-3">
            @foreach ($job->distinctSources() as $source)
                <a href="{{ $source->pivot->url }}" target="_blank" rel="noopener"
                   class="rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700">
                    {{ $source->type === 'manual' ? 'Buka pengumuman asli' : 'Lamar di '.$source->name }} &nearr;
                </a>
            @endforeach
        </div>

        <section id="tracker" class="mt-6 rounded-md border border-slate-200 bg-slate-50 p-4">
            @auth
                @if ($application)
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-sm font-semibold text-slate-700">Di tracker Anda</h2>
                        @include('applications.partials.status-badge', ['status' => $application->status])
                    </div>
                    <form method="POST" action="{{ route('applications.update', $application) }}" class="mt-3 space-y-3">
                        @csrf
                        @method('PUT')
                        <div>
                            <label for="status" class="block text-xs font-medium text-slate-600">Status</label>
                            <select id="status" name="status" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm sm:w-56">
                                @foreach (\App\Enums\ApplicationStatus::cases() as $status)
                                    <option value="{{ $status->value }}" @selected(old('status', $application->status->value) === $status->value)>{{ $status->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="notes" class="block text-xs font-medium text-slate-600">Catatan pribadi</label>
                            <textarea id="notes" name="notes" rows="3" maxlength="{{ \App\Models\JobApplication::NOTES_MAX_LENGTH }}"
                                      placeholder="Misalnya: kontak HR, tanggal interview, gaji yang ditawarkan"
                                      class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">{{ old('notes', $application->notes) }}</textarea>
                            @error('notes')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit" class="rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700">Simpan perubahan</button>
                    </form>
                    <form method="POST" action="{{ route('applications.destroy', $application) }}" class="mt-3"
                          onsubmit="return confirm('Hapus lowongan ini dari tracker?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm text-red-600 hover:underline">Hapus dari tracker</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('applications.store') }}" class="flex flex-wrap items-center justify-between gap-3">
                        @csrf
                        <input type="hidden" name="job_listing_id" value="{{ $job->id }}">
                        <p class="text-sm text-slate-600">Simpan lowongan ini untuk mencatat perkembangan lamaran Anda.</p>
                        <button type="submit" class="rounded-md bg-white px-4 py-2 text-sm font-semibold text-sky-700 ring-1 ring-sky-600 hover:bg-sky-50">Simpan ke tracker</button>
                    </form>
                @endif
            @else
                {{-- Through jobs.track, so login or registration comes back here. --}}
                <p class="text-sm text-slate-600">
                    <a href="{{ route('jobs.track', $job) }}" class="font-medium text-sky-700 hover:underline">Masuk atau daftar</a>
                    untuk menyimpan lowongan ini dan mencatat lamaran Anda.
                </p>
            @endauth
        </section>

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
