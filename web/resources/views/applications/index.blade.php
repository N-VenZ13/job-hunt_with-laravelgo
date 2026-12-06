@extends('layouts.app')

@section('title', 'Lamaran saya')

@php($statuses = \App\Enums\ApplicationStatus::cases())

@section('content')
    <h1 class="text-xl font-bold text-slate-900">Lamaran saya</h1>
    <p class="mt-1 text-sm text-slate-500">Lowongan yang Anda simpan dan sejauh mana lamarannya.</p>

    @if (session('status'))
        <p class="mt-4 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

    <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="Filter status">
        <a href="{{ route('applications.index') }}" @class([
            'rounded-full px-3 py-1',
            'bg-slate-800 text-white' => $currentStatus === null,
            'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50' => $currentStatus !== null,
        ])>Semua ({{ $counts->sum() }})</a>
        @foreach ($statuses as $status)
            <a href="{{ route('applications.index', ['status' => $status->value]) }}" @class([
                'rounded-full px-3 py-1',
                'bg-slate-800 text-white' => $currentStatus === $status,
                'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50' => $currentStatus !== $status,
            ])>{{ $status->label() }} ({{ $counts[$status->value] ?? 0 }})</a>
        @endforeach
    </nav>

    @if ($applications->isEmpty())
        <div class="mt-4 rounded-lg border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
            @if ($currentStatus)
                Tidak ada lamaran dengan status {{ $currentStatus->label() }}.
            @else
                Belum ada lowongan yang disimpan. Buka <a href="{{ route('jobs.index') }}" class="text-sky-700 hover:underline">daftar lowongan</a>
                lalu pilih "Simpan".
            @endif
        </div>
    @else
        <ul class="mt-4 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
            @foreach ($applications as $application)
                @php($job = $application->jobListing)
                <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <a href="{{ route('jobs.show', $job) }}" class="font-semibold text-slate-900 hover:text-sky-700 hover:underline">{{ $job->title }}</a>
                        <p class="mt-0.5 text-sm text-slate-600">
                            {{ $job->company }}
                            <span class="text-slate-400">·</span>
                            {{ $job->location ?? 'Lokasi tidak disebutkan' }}
                        </p>
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                            @include('applications.partials.status-badge', ['status' => $application->status])
                            @if ($job->closed_at)
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-slate-600">Lowongan ditutup</span>
                            @endif
                            <span title="{{ $application->updated_at->timezone(config('app.display_timezone'))->translatedFormat('j F Y H:i T') }}">
                                diubah {{ $application->updated_at->diffForHumans() }}
                            </span>
                        </div>
                        @if ($application->notes)
                            <p class="mt-2 text-sm text-slate-600">{{ \Illuminate\Support\Str::limit($application->notes, 140) }}</p>
                        @endif
                    </div>

                    <div class="flex shrink-0 flex-col gap-2 sm:items-end">
                        {{-- Status only; notes are edited on the job page and are kept as they are. --}}
                        <form method="POST" action="{{ route('applications.update', $application) }}" class="flex items-center gap-2">
                            @csrf
                            @method('PUT')
                            <label for="status-{{ $application->id }}" class="sr-only">Status</label>
                            <select id="status-{{ $application->id }}" name="status" class="rounded-md border border-slate-300 bg-white px-2 py-1 text-sm">
                                @foreach ($statuses as $status)
                                    <option value="{{ $status->value }}" @selected($application->status === $status)>{{ $status->label() }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded-md bg-sky-600 px-3 py-1 text-sm font-semibold text-white hover:bg-sky-700">Ubah</button>
                        </form>
                        <div class="flex gap-4 text-sm">
                            <a href="{{ route('jobs.show', $job) }}#tracker" class="text-sky-700 hover:underline">Catatan</a>
                            <form method="POST" action="{{ route('applications.destroy', $application) }}"
                                  onsubmit="return confirm('Hapus lowongan ini dari tracker?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-600 hover:underline">Hapus</button>
                            </form>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        @include('jobs.partials.pagination', ['paginator' => $applications])
    @endif
@endsection
