@extends('layouts.app')

@section('title', 'Status sumber')

@php($wib = fn ($time) => $time->timezone(config('app.display_timezone'))->translatedFormat('j F Y H:i T'))

@section('content')
    <h1 class="text-xl font-bold text-slate-900">Status sumber data</h1>
    <p class="mt-1 text-sm text-slate-600">
        <strong>{{ $healthyCount }} dari {{ $activeCount }}</strong> sumber aktif sehat.
        Fetcher mengambil setiap sumber paling sering 4 kali sehari, sesuai ketentuan sumbernya.
    </p>
    <p class="mt-2 text-xs text-slate-500">
        "Tertinggal" berarti sumber belum berhasil diambil lebih dari {{ \App\Queries\SourceHealth::STALE_AFTER_HOURS }} jam.
        Angka keberhasilan dan rata-rata durasi dihitung dari {{ \App\Queries\SourceHealth::WINDOW_DAYS }} hari terakhir.
    </p>

    @if ($sources->isEmpty())
        <div class="mt-6 rounded-lg border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
            Belum ada sumber data.
        </div>
    @else
        <ul class="mt-6 space-y-3">
            @foreach ($sources as $source)
                <li class="rounded-lg border border-slate-200 bg-white p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold text-slate-900">{{ $source->name }}</h2>
                        <span @class([
                            'rounded-full px-2 py-0.5 text-xs font-medium',
                            'bg-emerald-50 text-emerald-700' => $source->state === \App\Queries\SourceStatus::HEALTHY,
                            'bg-amber-50 text-amber-800' => $source->state === \App\Queries\SourceStatus::FAILING,
                            'bg-rose-50 text-rose-700' => $source->state === \App\Queries\SourceStatus::STALE,
                            'bg-slate-100 text-slate-600' => in_array($source->state, [\App\Queries\SourceStatus::NEVER, \App\Queries\SourceStatus::INACTIVE], true),
                        ])>{{ $source->stateLabel() }}</span>
                    </div>

                    @if ($source->errorLabel())
                        <p class="mt-2 text-sm text-amber-800">Error terakhir: {{ $source->errorLabel() }}</p>
                    @endif

                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-5">
                        <div>
                            <dt class="text-xs text-slate-500">Percobaan terakhir</dt>
                            <dd class="text-slate-700">
                                @if ($source->lastAttemptAt)
                                    <time datetime="{{ $source->lastAttemptAt->toIso8601String() }}" title="{{ $wib($source->lastAttemptAt) }}">{{ $source->lastAttemptAt->diffForHumans() }}</time>
                                @else
                                    –
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Terakhir berhasil</dt>
                            <dd class="text-slate-700">
                                @if ($source->lastSuccessAt)
                                    <time datetime="{{ $source->lastSuccessAt->toIso8601String() }}" title="{{ $wib($source->lastSuccessAt) }}">{{ $source->lastSuccessAt->diffForHumans() }}</time>
                                @else
                                    Belum pernah
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Berhasil ({{ \App\Queries\SourceHealth::WINDOW_DAYS }} hari)</dt>
                            <dd class="tabular-nums text-slate-700">{{ $source->successes }}/{{ $source->attempts }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Durasi terakhir · rata-rata</dt>
                            <dd class="tabular-nums text-slate-700">
                                {{ \App\Queries\SourceStatus::formatDuration($source->lastDurationMs) }}
                                · {{ \App\Queries\SourceStatus::formatDuration($source->averageDurationMs) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Lowongan terbuka</dt>
                            <dd class="tabular-nums text-slate-700">{{ $source->openListings }}</dd>
                        </div>
                    </dl>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
