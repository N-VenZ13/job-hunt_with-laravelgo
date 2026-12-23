@extends('layouts.app')

@section('title', $job->title)

@section('width', 'max-w-[82.5rem] md:px-10')

@php
    $years = $job->min_experience_years;
    $facts = array_filter([
        'Level' => \App\Models\JobListing::LEVELS[$job->level] ?? null,
        'Tipe kerja' => \App\Models\JobListing::REMOTE_TYPES[$job->remote_type] ?? null,
        'Lokasi' => $job->location ?? 'Tidak disebutkan',
        'Gaji' => $job->salary_label,
        'Dipublikasikan' => $job->published_at->diffForHumans(),
    ]);
    $field = 'mt-1.5 w-full rounded-xl border border-edge bg-white px-3 text-base';
@endphp

@section('hero')
    <a href="{{ route('jobs.index') }}" class="-mt-2 inline-flex min-h-11 items-center font-semibold hover:underline">&larr; Semua lowongan</a>

    @if ($job->closed_at)
        <p class="mt-2 rounded-xl bg-sun px-4 py-3 font-semibold text-ink">
            Lowongan ini sudah tidak tercantum di sumbernya sejak
            {{ $job->closed_at->timezone(config('app.display_timezone'))->translatedFormat('j F Y') }}.
        </p>
    @endif

    <div class="mt-3 flex flex-col gap-x-16 gap-y-7 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <h1 class="text-balance text-[2.0625rem] font-extrabold leading-[1.1] tracking-[-0.035em] sm:text-[2.75rem] xl:text-[3.375rem]">{{ $job->title }}</h1>
            <p class="mt-3 text-xl font-semibold">{{ $job->company }}</p>
            <dl class="mt-7 flex flex-wrap gap-x-12 gap-y-4">
                @foreach ($facts as $name => $value)
                    <div>
                        <dt class="text-[0.9375rem] text-brand-tint">{{ $name }}</dt>
                        <dd class="text-lg font-bold">
                            @if ($name === 'Dipublikasikan')
                                <time datetime="{{ $job->published_at->toIso8601String() }}"
                                      title="{{ $job->published_at->timezone(config('app.display_timezone'))->translatedFormat('j F Y H:i T') }}">{{ $value }}</time>
                            @else
                                {{ $value }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </div>

        @if ($years !== null)
            {{-- The same giant number that groups the home page. --}}
            <p class="flex flex-none items-center gap-4 font-semibold lg:flex-col lg:items-end lg:gap-1 lg:text-right">
                <span aria-hidden="true" class="text-[5rem] font-extrabold leading-[0.74] text-sun lg:py-5 lg:text-[15rem]">{{ $years }}</span>
                <span class="text-lg">{{ $job->experience_label }}</span>
            </p>
        @endif
    </div>
@endsection

@section('content')
    @if (session('status'))
        <p class="mb-6 rounded-xl bg-emerald-50 px-4 py-3 text-emerald-800">{{ session('status') }}</p>
    @endif

    <div class="flex flex-col gap-10 lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:gap-x-20">
        <div class="min-w-0">
            @if ($job->tags->isNotEmpty())
                <h2 class="text-xl font-bold tracking-tight">Teknologi</h2>
                <div class="mb-8 text-lg">@include('jobs.partials.tags')</div>
            @endif

            @if ($job->description)
                <h2 class="text-xl font-bold tracking-tight">Deskripsi</h2>
                {{-- Plain text from the fetcher, escaped by {{ }}; line breaks kept with pre-line. --}}
                @if ($job->showsFullDescription())
                    <div class="mt-3 max-w-[68ch] whitespace-pre-line text-[1.0625rem] leading-relaxed">{{ $job->description }}</div>
                @else
                    <div class="mt-3 max-w-[68ch] whitespace-pre-line text-[1.0625rem] leading-relaxed">{{ $job->description_excerpt }}</div>
                    @if ($source = $job->distinctSources()->first())
                        <a href="{{ $source->pivot->url }}" target="_blank" rel="noopener" class="mt-3 inline-flex min-h-11 items-center gap-2 font-semibold text-brand underline">
                            Baca deskripsi lengkap di halaman {{ $source->name }}
                            <x-icon-out />
                        </a>
                    @endif
                @endif
            @endif

            @if ($job->distinctSources()->isNotEmpty())
                {{-- Several sources allow showing their listings only when they are named and linked. --}}
                <p class="mt-6 text-mute">
                    Sumber:
                    @foreach ($job->distinctSources() as $source)
                        <a href="{{ $source->pivot->url }}" target="_blank" rel="noopener" class="font-semibold text-brand underline">{{ $source->name }}</a>@if (! $loop->last), @endif
                    @endforeach
                </p>
            @endif

            @if ($similar?->isNotEmpty())
                <section class="mt-14">
                    <h2 class="mb-4 text-[1.4375rem] font-bold leading-tight tracking-tight lg:text-[1.6875rem]">Lowongan lain yang {{ $years === 0 ? 'menerima' : 'minta' }} {{ $years }} tahun</h2>
                    <ul>
                        @foreach ($similar as $other)
                            @include('jobs.partials.row', ['job' => $other, 'hideExperience' => true])
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        {{-- On phones this wrapper disappears (display: contents), so the apply
             buttons become the last item of the page and stick to the bottom of
             the screen while reading. From lg up it is a column that follows along. --}}
        <div class="contents lg:sticky lg:top-6 lg:block lg:self-start">
            @if ($job->distinctSources()->isNotEmpty())
                <div class="sticky bottom-0 z-10 order-last -mx-5 flex gap-3 border-t border-line bg-white px-5 py-3 md:-mx-10 md:px-10 lg:static lg:mx-0 lg:flex-col lg:border-0 lg:p-0">
                    @foreach ($job->distinctSources() as $source)
                        <a href="{{ $source->pivot->url }}" target="_blank" rel="noopener"
                           class="flex min-h-13 min-w-0 flex-1 items-center justify-center gap-2.5 rounded-full bg-brand px-5 text-center font-semibold leading-tight text-white hover:bg-brand-dark">
                            {{ $source->type === 'manual' ? 'Buka pengumuman asli' : 'Lamar di '.$source->name }}
                            <x-icon-out />
                        </a>
                    @endforeach
                </div>
            @endif

            <section id="tracker" class="scroll-mt-6 rounded-2xl bg-soft p-6 lg:mt-5">
                @auth
                    @if ($application)
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="text-lg font-bold">Di tracker kamu</h2>
                            @include('applications.partials.status-badge', ['status' => $application->status])
                        </div>
                        <form method="POST" action="{{ route('applications.update', $application) }}" class="mt-4 space-y-4">
                            @csrf
                            @method('PUT')
                            <div>
                                <label for="status" class="font-semibold">Status</label>
                                <select id="status" name="status" class="{{ $field }} h-12">
                                    @foreach (\App\Enums\ApplicationStatus::cases() as $status)
                                        <option value="{{ $status->value }}" @selected(old('status', $application->status->value) === $status->value)>{{ $status->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="notes" class="font-semibold">Catatan pribadi</label>
                                <textarea id="notes" name="notes" rows="4" maxlength="{{ \App\Models\JobApplication::NOTES_MAX_LENGTH }}"
                                          placeholder="Misalnya: kontak HR, tanggal interview, gaji yang ditawarkan"
                                          class="{{ $field }} py-2.5">{{ old('notes', $application->notes) }}</textarea>
                                @error('notes')
                                    <p class="mt-1 text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                            <button type="submit" class="min-h-12 w-full rounded-full border-[1.5px] border-ink bg-white px-5 font-semibold hover:bg-ink hover:text-white">Simpan perubahan</button>
                        </form>
                        <form method="POST" action="{{ route('applications.destroy', $application) }}" class="mt-2"
                              onsubmit="return confirm('Hapus lowongan ini dari tracker?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="min-h-11 font-semibold text-red-700 hover:underline">Hapus dari tracker</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('applications.store') }}">
                            @csrf
                            <input type="hidden" name="job_listing_id" value="{{ $job->id }}">
                            <p>Simpan lowongan ini untuk mencatat perkembangan lamaranmu.</p>
                            <button type="submit" class="mt-4 min-h-12 w-full rounded-full border-[1.5px] border-ink bg-white px-5 font-semibold hover:bg-ink hover:text-white">Simpan ke tracker</button>
                        </form>
                    @endif
                @else
                    {{-- Through jobs.track, so login or registration comes back here. --}}
                    <p>
                        <a href="{{ route('jobs.track', $job) }}" class="font-semibold text-brand underline">Masuk atau daftar</a>
                        untuk menyimpan lowongan ini dan mencatat lamaranmu.
                    </p>
                @endauth
            </section>
        </div>
    </div>
@endsection
