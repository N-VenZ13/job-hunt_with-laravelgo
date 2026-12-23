@extends('layouts.app')

@section('title', 'Statistik')

@php
    $format = fn (int $number) => number_format($number, 0, ',', '.');
    $rows = 'grid grid-cols-[minmax(5rem,auto)_minmax(3rem,1fr)_auto] gap-x-3.5';
    $heading = 'text-xl font-bold tracking-tight';
@endphp

@section('hero')
    <x-page-title :subtitle="$leader ? 'Diminta '.$format($leader->companies).' dari '.$format($summary['companies']).' perusahaan yang lowongannya kami kumpulkan' : null">
        @if ($leader)
            {{ $category ? \App\Models\Tag::CATEGORIES[$category].': ' : '' }}{{ $leader->name }} paling banyak dicari
        @else
            Statistik lowongan
        @endif
        <x-slot:aside>
            <ul class="flex flex-wrap gap-x-12 gap-y-4 font-semibold">
                <li><span class="block text-[2.75rem] font-extrabold leading-none tracking-[-0.035em]">{{ $format($summary['openListings']) }}</span> lowongan terbuka</li>
                <li><span class="block text-[2.75rem] font-extrabold leading-none tracking-[-0.035em]">{{ $format($summary['companies']) }}</span> perusahaan</li>
            </ul>
        </x-slot:aside>
    </x-page-title>
@endsection

@section('content')
    <p class="mb-10 max-w-[80ch] text-mute">
        Datanya masih sedikit dan hanya dari sumber yang terbuka, jadi angka di sini menggambarkan lowongan yang kami kumpulkan, bukan seluruh pasar kerja.
        @if ($summary['lastFetchedAt'])
            Terakhir diambil
            <time datetime="{{ $summary['lastFetchedAt']->toIso8601String() }}"
                  title="{{ $summary['lastFetchedAt']->timezone(config('app.display_timezone'))->translatedFormat('j F Y H:i T') }}">{{ $summary['lastFetchedAt']->diffForHumans() }}</time>.
        @endif
    </p>

    <div class="grid gap-x-20 gap-y-14 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:items-start">
        <section aria-labelledby="skills">
            <h2 id="skills" class="{{ $heading }}">Skill menurut jumlah perusahaan</h2>
            <p class="mt-1.5 max-w-[68ch] text-[0.9375rem] text-mute">
                Bukan menurut jumlah lowongan, supaya satu perusahaan yang membuka banyak posisi dengan stack sama tidak mendominasi.
                Teknologi dideteksi otomatis dari judul dan deskripsi.
            </p>

            <nav class="my-5 flex flex-wrap gap-2.5" aria-label="Kategori">
                <x-chip :href="route('stats')" :current="$category === null">Semua</x-chip>
                @foreach (\App\Models\Tag::CATEGORIES as $value => $label)
                    <x-chip :href="route('stats', ['category' => $value])" :current="$category === $value">{{ $label }}</x-chip>
                @endforeach
            </nav>

            @if ($tags->isEmpty())
                <p class="text-mute">Belum ada data. Tag diisi oleh fetcher setiap kali lowongan diambil.</p>
            @else
                <ul class="{{ $rows }}">
                    @foreach ($tags as $tag)
                        @include('stats.partials.bar', [
                            'label' => $tag->name,
                            'value' => $tag->companies,
                            'max' => $tags->max('companies'),
                            'unit' => 'perusahaan',
                            'extra' => $tag->listings.' lowongan',
                            'href' => route('jobs.index', ['tag' => $tag->slug]),
                            'first' => $tag->companies === $tags->max('companies'),
                        ])
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="space-y-14">
            <section aria-labelledby="cities">
                <h2 id="cities" class="{{ $heading }} mb-3">Lowongan per kota</h2>
                @if ($cities->isEmpty())
                    <p class="text-mute">Belum ada lowongan terbuka.</p>
                @else
                    <ul class="{{ $rows }}">
                        @foreach ($cities as $row)
                            @include('stats.partials.bar', [
                                'label' => $row->city ?? 'Remote / tanpa kota',
                                'value' => $row->listings,
                                'max' => $cities->max('listings'),
                                'first' => $row->listings === $cities->max('listings'),
                            ])
                        @endforeach
                    </ul>
                @endif
            </section>

            <section aria-labelledby="weeks">
                <h2 id="weeks" class="{{ $heading }}">Lowongan baru per minggu</h2>
                <p class="mb-3 mt-1.5 text-[0.9375rem] text-mute">
                    Yang pertama kali kami lihat setiap minggu (Senin–Minggu, WIB), termasuk yang sekarang sudah ditutup.
                </p>
                <ul class="{{ $rows }}">
                    @foreach ($weeks as $row)
                        @include('stats.partials.bar', [
                            'label' => $row['week']->translatedFormat('j M Y'),
                            'value' => $row['listings'],
                            'max' => $weeks->max('listings'),
                        ])
                    @endforeach
                </ul>
            </section>
        </div>
    </div>
@endsection
