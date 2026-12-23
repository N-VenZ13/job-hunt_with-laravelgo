@extends('layouts.app')

@section('title', 'Status sumber')

@php($wib = fn ($time) => $time->timezone(config('app.display_timezone'))->translatedFormat('j F Y H:i T'))

@section('hero')
    <x-page-title subtitle="Setiap sumber diambil paling sering 4 kali sehari, sesuai ketentuannya">
        {{ $activeCount > 0 ? "{$healthyCount} dari {$activeCount} sumber sehat" : 'Status sumber data' }}
    </x-page-title>
@endsection

@section('content')
    @if ($sources->isEmpty())
        <p class="rounded-2xl bg-soft p-8">Belum ada sumber data.</p>
    @else
        <p class="mb-8 max-w-[80ch] text-mute">
            "Tertinggal" berarti sumber belum berhasil diambil lebih dari {{ \App\Queries\SourceHealth::STALE_AFTER_HOURS }} jam.
            Angka keberhasilan dan rata-rata durasi dihitung dari {{ \App\Queries\SourceHealth::WINDOW_DAYS }} hari terakhir.
        </p>

        <ul>
            @foreach ($sources as $source)
                <li class="grid gap-x-10 gap-y-3 border-t border-line py-5 lg:grid-cols-[17rem_minmax(0,1fr)]">
                    <div>
                        <h2 class="text-lg font-bold leading-snug tracking-tight">{{ $source->name }}</h2>
                        <p class="mt-1.5">
                            <span @class([
                                'rounded-md px-2 text-[0.9375rem] font-semibold',
                                'bg-emerald-50 text-emerald-800' => $source->state === \App\Queries\SourceStatus::HEALTHY,
                                'bg-amber-100 text-amber-900' => $source->state === \App\Queries\SourceStatus::FAILING,
                                'bg-red-700 text-white' => $source->state === \App\Queries\SourceStatus::STALE,
                                'text-mute ring-1 ring-inset ring-edge' => in_array($source->state, [\App\Queries\SourceStatus::NEVER, \App\Queries\SourceStatus::INACTIVE], true),
                            ])>{{ $source->stateLabel() }}</span>
                        </p>
                        @if ($source->errorLabel())
                            <p class="mt-2 text-[0.9375rem]">Error terakhir: {{ $source->errorLabel() }}</p>
                        @endif
                    </div>

                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-3 min-[75rem]:grid-cols-5">
                        <div>
                            <dt class="text-[0.9375rem] text-mute">Percobaan terakhir</dt>
                            <dd class="font-semibold">
                                @if ($source->lastAttemptAt)
                                    <time datetime="{{ $source->lastAttemptAt->toIso8601String() }}" title="{{ $wib($source->lastAttemptAt) }}">{{ $source->lastAttemptAt->diffForHumans() }}</time>
                                @else
                                    –
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[0.9375rem] text-mute">Terakhir berhasil</dt>
                            <dd class="font-semibold">
                                @if ($source->lastSuccessAt)
                                    <time datetime="{{ $source->lastSuccessAt->toIso8601String() }}" title="{{ $wib($source->lastSuccessAt) }}">{{ $source->lastSuccessAt->diffForHumans() }}</time>
                                @else
                                    Belum pernah
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[0.9375rem] text-mute">Berhasil ({{ \App\Queries\SourceHealth::WINDOW_DAYS }} hari)</dt>
                            <dd class="font-semibold tabular-nums">{{ $source->successes }}/{{ $source->attempts }}</dd>
                        </div>
                        <div>
                            <dt class="text-[0.9375rem] text-mute">Durasi terakhir</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ \App\Queries\SourceStatus::formatDuration($source->lastDurationMs) }}
                                <span class="block text-[0.9375rem] font-normal text-mute">rata-rata {{ \App\Queries\SourceStatus::formatDuration($source->averageDurationMs) }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[0.9375rem] text-mute">Lowongan terbuka</dt>
                            <dd class="font-semibold tabular-nums">{{ $source->openListings }}</dd>
                        </div>
                    </dl>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
