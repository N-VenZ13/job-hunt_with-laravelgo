@extends('layouts.app')

@section('title', 'Statistik')

@section('content')
    <h1 class="text-xl font-bold text-slate-900">Statistik lowongan</h1>
    <p class="mt-1 text-sm text-slate-600">
        Dihitung dari <strong>{{ number_format($summary['openListings'], 0, ',', '.') }} lowongan terbuka</strong>
        dari <strong>{{ number_format($summary['companies'], 0, ',', '.') }} perusahaan</strong>.
        @if ($summary['lastFetchedAt'])
            Data terakhir diambil
            <time datetime="{{ $summary['lastFetchedAt']->toIso8601String() }}"
                  title="{{ $summary['lastFetchedAt']->timezone(config('app.display_timezone'))->translatedFormat('j F Y H:i T') }}">{{ $summary['lastFetchedAt']->diffForHumans() }}</time>.
        @endif
    </p>
    <p class="mt-2 text-xs text-slate-500">
        Datanya masih sedikit dan hanya dari sumber yang terbuka, jadi angka di sini menggambarkan lowongan yang kami kumpulkan, bukan seluruh pasar kerja.
    </p>

    <section class="mt-8 rounded-lg border border-slate-200 bg-white p-5" aria-labelledby="skills">
        <h2 id="skills" class="font-semibold text-slate-900">Skill paling dicari</h2>
        <p class="mt-1 text-xs text-slate-500">
            Diurutkan menurut jumlah perusahaan yang memintanya, supaya satu perusahaan yang membuka banyak posisi dengan stack sama tidak mendominasi.
            Teknologi dideteksi otomatis dari judul dan deskripsi.
        </p>

        <nav class="mt-4 flex flex-wrap gap-2 text-xs" aria-label="Kategori">
            <a href="{{ route('stats') }}" @class([
                'rounded-full px-3 py-1',
                'bg-slate-800 text-white' => $category === null,
                'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50' => $category !== null,
            ])>Semua</a>
            @foreach (\App\Models\Tag::CATEGORIES as $value => $label)
                <a href="{{ route('stats', ['category' => $value]) }}" @class([
                    'rounded-full px-3 py-1',
                    'bg-slate-800 text-white' => $category === $value,
                    'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50' => $category !== $value,
                ])>{{ $label }}</a>
            @endforeach
        </nav>

        @if ($tags->isEmpty())
            <p class="mt-4 text-sm text-slate-500">Belum ada data. Tag diisi oleh fetcher setiap kali lowongan diambil.</p>
        @else
            <ul class="mt-4 grid grid-cols-[minmax(5rem,auto)_minmax(3rem,1fr)_auto] gap-x-3 gap-y-2">
                @foreach ($tags as $tag)
                    @include('stats.partials.bar', [
                        'label' => $tag->name,
                        'value' => $tag->companies,
                        'max' => $tags->max('companies'),
                        'detail' => $tag->listings.' lowongan · '.$tag->companies.' perusahaan',
                        'href' => route('jobs.index', ['tag' => $tag->slug]),
                    ])
                @endforeach
            </ul>
        @endif
    </section>

    <section class="mt-6 rounded-lg border border-slate-200 bg-white p-5" aria-labelledby="cities">
        <h2 id="cities" class="font-semibold text-slate-900">Lowongan terbuka per kota</h2>
        @if ($cities->isEmpty())
            <p class="mt-4 text-sm text-slate-500">Belum ada lowongan terbuka.</p>
        @else
            <ul class="mt-4 grid grid-cols-[minmax(5rem,auto)_minmax(3rem,1fr)_auto] gap-x-3 gap-y-2">
                @foreach ($cities as $row)
                    @include('stats.partials.bar', [
                        'label' => $row->city ?? 'Remote / tanpa kota',
                        'value' => $row->listings,
                        'max' => $cities->max('listings'),
                    ])
                @endforeach
            </ul>
        @endif
    </section>

    <section class="mt-6 rounded-lg border border-slate-200 bg-white p-5" aria-labelledby="weeks">
        <h2 id="weeks" class="font-semibold text-slate-900">Lowongan baru per minggu</h2>
        <p class="mt-1 text-xs text-slate-500">
            Lowongan yang pertama kali kami lihat setiap minggu (Senin–Minggu, WIB), termasuk yang sekarang sudah ditutup.
        </p>
        <ul class="mt-4 grid grid-cols-[minmax(5rem,auto)_minmax(3rem,1fr)_auto] gap-x-3 gap-y-2">
            @foreach ($weeks as $row)
                @include('stats.partials.bar', [
                    'label' => 'Minggu '.$row['week']->translatedFormat('j M Y'),
                    'value' => $row['listings'],
                    'max' => $weeks->max('listings'),
                ])
            @endforeach
        </ul>
    </section>
@endsection
