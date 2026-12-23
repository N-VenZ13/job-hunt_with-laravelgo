@extends('layouts.app')

@php
    $filters = $search->filters;
    $select = 'mt-1.5 h-12 w-full rounded-xl border border-edge bg-white px-3 text-base text-ink';
@endphp

@section('width', 'max-w-[82.5rem] md:px-10')

@section('hero')
    {{-- On phones: heading, chart, form. From lg up the chart sits beside both. --}}
    <div class="grid gap-x-16 gap-y-7 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] lg:items-end">
        <h1 class="whitespace-pre-line text-balance text-[2.0625rem] font-extrabold leading-[1.1] tracking-[-0.035em] sm:text-[2.75rem] xl:text-[3.375rem]">{{ $heading }}</h1>

        <x-experience-chart :$search :$counts :$years class="lg:col-start-2 lg:row-span-2 lg:row-start-1" />

        <form method="GET" action="{{ route('jobs.index') }}" aria-label="Cari lowongan">
            @isset($filters['experience'])
                <input type="hidden" name="experience" value="{{ $filters['experience'] }}">
            @endisset
            <div class="flex flex-wrap gap-2.5">
                <label for="q" class="sr-only">Kata kunci</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Judul atau perusahaan"
                       class="h-13 min-w-0 flex-[3_1_13rem] rounded-xl bg-white px-4 text-base text-ink placeholder:text-mute">
                <label for="location" class="sr-only">Lokasi</label>
                <input id="location" name="location" type="text" value="{{ $filters['location'] ?? '' }}" maxlength="100" placeholder="Kota atau negara"
                       class="h-13 min-w-0 flex-[2_1_9rem] rounded-xl bg-white px-4 text-base text-ink placeholder:text-mute">
                <button type="submit" class="h-13 flex-[1_0_auto] rounded-full bg-ink px-7 font-semibold hover:bg-black">Cari</button>
            </div>
            {{-- Stays closed: the filters in use are listed below the header anyway. --}}
            <details class="group mt-3">
                <summary class="inline-flex min-h-11 cursor-pointer items-center gap-2 font-semibold">
                    Filter lain
                    <svg viewBox="0 0 18 18" class="size-4 group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M4 7l5 5 5-5" /></svg>
                </summary>
                <div class="mt-2 grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="level" class="font-semibold">Level</label>
                        <select id="level" name="level" class="{{ $select }}">
                            <option value="">Semua</option>
                            @foreach (\App\Models\JobListing::LEVELS as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['level'] ?? null) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="remote" class="font-semibold">Tipe kerja</label>
                        <select id="remote" name="remote" class="{{ $select }}">
                            <option value="">Semua</option>
                            @foreach (\App\Models\JobListing::REMOTE_TYPES as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['remote'] ?? null) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="tag" class="font-semibold">Teknologi</label>
                        <select id="tag" name="tag" class="{{ $select }}">
                            <option value="">Semua</option>
                            @foreach ($tags as $tag)
                                <option value="{{ $tag->slug }}" @selected(($filters['tag'] ?? null) === $tag->slug)>{{ $tag->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <label class="mt-3 flex min-h-11 items-center gap-2.5">
                    <input type="checkbox" name="in_description" value="1" class="size-4.5 accent-sun"
                           @checked($filters['in_description'] ?? false)>
                    Cari juga di deskripsi
                </label>
            </details>
        </form>
    </div>
@endsection

@section('content')
    @if (session('status'))
        <p class="mb-6 rounded-xl bg-emerald-50 px-4 py-3 text-emerald-800">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <p class="mb-6 rounded-xl bg-amber-50 px-4 py-3 text-amber-800">
            Beberapa filter di tautan tidak valid, jadi semua lowongan ditampilkan.
        </p>
    @endif

    @unless ($search->isEmpty())
        <div class="mb-8 flex flex-wrap items-center gap-2.5">
            @foreach ($search->activeFilters() as $active)
                <a href="{{ $active['url'] }}" aria-label="Hapus filter {{ $active['label'] }}"
                   class="inline-flex min-h-11 items-center gap-2 rounded-full border border-brand bg-soft px-4 font-semibold text-brand hover:bg-white">
                    {{ $active['label'] }}
                    <svg viewBox="0 0 18 18" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M4 4l10 10M14 4L4 14" /></svg>
                </a>
            @endforeach
            <a href="{{ route('jobs.index') }}" class="inline-flex min-h-11 items-center px-2 text-mute underline">Reset</a>

            <div class="sm:ml-auto">
                @if ($search->searchesDescriptions())
                    {{-- Alerts search title and company only; saving here would silently drop the choice. --}}
                    <p class="text-mute">Pencarian di deskripsi tidak bisa disimpan sebagai alert.</p>
                @elseif (isset($filters['experience']))
                    {{-- Nor do they know experience yet. --}}
                    <p class="text-mute">Pilihan pengalaman belum bisa disimpan sebagai alert.</p>
                @elseif ($search->alertFields() !== [])
                    {{-- Guests are sent to login first and come back to this form afterwards. --}}
                    <a href="{{ route('alerts.create', $search->alertFields()) }}" class="inline-flex min-h-11 items-center font-semibold text-brand underline">Simpan pencarian ini sebagai alert</a>
                @endif
            </div>
        </div>
    @endunless

    @if ($reachable)
        <x-job-group number="0" title="Bisa kamu lamar sekarang" :subtitle="$counts[0].' lowongan menerima 0 tahun'" class="mb-14">
            <ul>
                @foreach ($reachable as $job)
                    @include('jobs.partials.row', ['hideExperience' => true])
                @endforeach
            </ul>
            @if ($counts[0] > $reachable->count())
                <p class="border-t border-line pt-3"><a href="{{ $search->url(['experience' => 0]) }}" class="inline-flex min-h-11 items-center font-semibold text-brand underline">Lihat {{ $counts[0] - $reachable->count() }} lainnya</a></p>
            @endif
        </x-job-group>
    @endif

    @if ($years !== null && ! $search->isEmpty() && $jobs->isNotEmpty())
        <x-job-group :number="$years === \App\Queries\JobSearch::MAX_YEARS ? '8+' : $years" title="Bisa kamu lamar sekarang"
                     :subtitle="number_format($jobs->total(), 0, ',', '.').' lowongan'" class="mb-14">
            @include('jobs.partials.results')
        </x-job-group>
    @endif

    @if ($nextStep)
        <x-job-group :number="$next" title="Selangkah lagi" :subtitle="$counts[$next].' lowongan minta '.$next.' tahun'" muted class="mb-14">
            <ul>
                @foreach ($nextStep as $job)
                    @include('jobs.partials.row', ['hideExperience' => true])
                @endforeach
            </ul>
            @if ($counts[$next] > $nextStep->count())
                <p class="border-t border-line pt-3"><a href="{{ $search->url(['experience' => $next]) }}" class="inline-flex min-h-11 items-center font-semibold text-brand underline">Lihat semua sampai {{ $next }} tahun</a></p>
            @endif
        </x-job-group>
    @endif

    @if ($years === null || $search->isEmpty() || $jobs->isEmpty())
        <section>
            <div class="mb-4 flex flex-wrap items-baseline gap-x-4">
                <h2 class="text-[1.4375rem] font-bold tracking-tight lg:text-[1.6875rem]">{{ $search->isEmpty() ? 'Semua lowongan terbaru' : 'Hasil pencarian' }}</h2>
                <p class="text-mute">{{ number_format($jobs->total(), 0, ',', '.') }} lowongan</p>
            </div>
            @include('jobs.partials.results')
        </section>
    @endif

    @if ($years !== null && $counts['unknown'] > 0 && $jobs->onFirstPage())
        <p class="mt-8"><a href="{{ $search->url(['experience' => 'unknown']) }}" class="inline-flex min-h-11 items-center font-semibold text-brand underline">Lihat juga {{ $counts['unknown'] }} lowongan yang tidak menyebut pengalaman</a></p>
    @endif
@endsection
