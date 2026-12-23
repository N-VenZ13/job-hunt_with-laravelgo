@extends('layouts.app')

@section('title', 'Lamaran saya')

@php($statuses = \App\Enums\ApplicationStatus::cases())

@section('hero')
    <x-page-title subtitle="Lowongan yang kamu simpan dan sejauh mana prosesnya">Lamaran saya</x-page-title>
@endsection

@section('content')
    @if (session('status'))
        <x-notice>{{ session('status') }}</x-notice>
    @endif

    <nav class="mb-6 flex flex-wrap gap-2.5" aria-label="Filter status">
        <x-chip :href="route('applications.index')" :current="$currentStatus === null">Semua ({{ $counts->sum() }})</x-chip>
        @foreach ($statuses as $status)
            <x-chip :href="route('applications.index', ['status' => $status->value])" :current="$currentStatus === $status">{{ $status->label() }} ({{ $counts[$status->value] ?? 0 }})</x-chip>
        @endforeach
    </nav>

    @if ($applications->isEmpty())
        <p class="rounded-2xl bg-soft p-8">
            @if ($currentStatus)
                Tidak ada lamaran dengan status {{ $currentStatus->label() }}.
            @else
                Belum ada lowongan yang disimpan. Buka <a href="{{ route('jobs.index') }}" class="font-semibold text-brand underline">daftar lowongan</a>
                lalu pilih "Simpan".
            @endif
        </p>
    @else
        <ul>
            @foreach ($applications as $application)
                @php($job = $application->jobListing)
                <li class="flex flex-col gap-x-10 gap-y-3 border-t border-line py-5 md:flex-row md:justify-between">
                    <div class="min-w-0 md:flex-1">
                        <a href="{{ route('jobs.show', $job) }}" class="text-lg font-bold leading-snug tracking-tight hover:text-brand hover:underline sm:text-[1.3125rem]">{{ $job->title }}</a>
                        <p class="mt-1 text-mute">{{ $job->company }}, {{ $job->location ?? 'lokasi tidak disebutkan' }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[0.9375rem] text-mute">
                            @include('applications.partials.status-badge', ['status' => $application->status])
                            @if ($job->closed_at)
                                <span class="font-semibold text-ink">Lowongan ditutup</span>
                            @endif
                            <span title="{{ $application->updated_at->timezone(config('app.display_timezone'))->translatedFormat('j F Y H:i T') }}">
                                diubah {{ $application->updated_at->diffForHumans() }}
                            </span>
                        </div>
                        @if ($application->notes)
                            <p class="mt-3 max-w-[68ch] rounded-xl bg-soft px-4 py-2.5">{{ \Illuminate\Support\Str::limit($application->notes, 140) }}</p>
                        @endif
                    </div>

                    <div class="flex-none md:w-72">
                        {{-- Status only; notes are edited on the job page and are kept as they are. --}}
                        <form method="POST" action="{{ route('applications.update', $application) }}" class="flex items-center gap-2.5">
                            @csrf
                            @method('PUT')
                            <label for="status-{{ $application->id }}" class="sr-only">Status {{ $job->title }}</label>
                            <select id="status-{{ $application->id }}" name="status" class="h-12 min-w-0 flex-1 rounded-xl border border-edge bg-white px-3 text-base">
                                @foreach ($statuses as $status)
                                    <option value="{{ $status->value }}" @selected($application->status === $status)>{{ $status->label() }}</option>
                                @endforeach
                            </select>
                            <x-button variant="outline">Ubah</x-button>
                        </form>
                        <div class="mt-1 flex gap-6 font-semibold">
                            <a href="{{ route('jobs.show', $job) }}#tracker" class="inline-flex min-h-11 items-center text-brand underline">{{ $application->notes ? 'Ubah catatan' : 'Tulis catatan' }}</a>
                            <form method="POST" action="{{ route('applications.destroy', $application) }}"
                                  onsubmit="return confirm('Hapus lowongan ini dari tracker?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="min-h-11 text-red-700 hover:underline">Hapus</button>
                            </form>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        @include('jobs.partials.pagination', ['paginator' => $applications])
    @endif
@endsection
