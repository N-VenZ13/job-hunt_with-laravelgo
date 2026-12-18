@extends('layouts.app')

@section('title', 'Kelola lowongan')

@section('content')
    <div class="flex items-center justify-between gap-4">
        <h1 class="text-xl font-bold text-slate-900">Kelola lowongan</h1>
        <a href="{{ route('admin.listings.create') }}" class="rounded-md bg-sky-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-sky-700">Tambah lowongan</a>
    </div>
    <p class="mt-1 text-sm text-slate-500">
        Lowongan yang diisi manual. Perubahan di sini tampil di website saat fetcher berjalan berikutnya, biasanya dalam satu jam.
    </p>

    @if (session('status'))
        <p class="mt-4 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

    @if ($listings->isEmpty())
        <div class="mt-6 rounded-lg border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
            Belum ada lowongan manual.
        </div>
    @else
        <ul class="mt-6 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
            @foreach ($listings as $listing)
                <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900">{{ $listing->title }}</p>
                        <p class="mt-0.5 text-sm text-slate-600">
                            {{ $listing->company }}
                            <span class="text-slate-400">·</span>
                            {{ $listing->location }}
                        </p>
                        <p class="mt-0.5 text-xs">
                            @if ($listing->isExpired())
                                <span class="text-slate-500">Berakhir {{ $listing->last_day->translatedFormat('j F Y') }}</span>
                            @else
                                <span class="text-emerald-700">Berlaku sampai {{ $listing->last_day->translatedFormat('j F Y') }}</span>
                            @endif
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-4 text-sm">
                        <a href="{{ $listing->url }}" target="_blank" rel="noopener" class="text-sky-700 hover:underline">Pengumuman &nearr;</a>
                        <a href="{{ route('admin.listings.edit', $listing) }}" class="text-sky-700 hover:underline">Ubah</a>
                        <form method="POST" action="{{ route('admin.listings.destroy', $listing) }}"
                              onsubmit="return confirm('Hapus lowongan ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:underline">Hapus</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>

        @include('jobs.partials.pagination', ['paginator' => $listings])
    @endif
@endsection
