@extends('layouts.app')

@section('title', 'Kelola lowongan')

@section('hero')
    <x-page-title subtitle="Lowongan yang diisi manual. Perubahan di sini tampil di website saat fetcher berjalan berikutnya, biasanya dalam satu jam.">
        Kelola lowongan
        <x-slot:aside>
            <x-button :href="route('admin.listings.create')" variant="on-brand">Tambah lowongan</x-button>
        </x-slot:aside>
    </x-page-title>
@endsection

@section('content')
    @if (session('status'))
        <x-notice>{{ session('status') }}</x-notice>
    @endif

    @if ($listings->isEmpty())
        <p class="rounded-2xl bg-soft p-8">Belum ada lowongan manual.</p>
    @else
        <ul>
            @foreach ($listings as $listing)
                <li class="flex flex-col gap-x-10 gap-y-2 border-t border-line py-5 md:flex-row md:items-center md:justify-between">
                    <div class="min-w-0">
                        <p class="text-lg font-bold leading-snug tracking-tight sm:text-[1.3125rem]">{{ $listing->title }}</p>
                        <p class="mt-1 text-mute">{{ $listing->company }}, {{ $listing->location }}</p>
                        <p class="mt-1 text-[0.9375rem] font-semibold {{ $listing->isExpired() ? 'text-mute' : 'text-emerald-800' }}">
                            {{ $listing->isExpired() ? 'Berakhir' : 'Berlaku sampai' }} {{ $listing->last_day->translatedFormat('j F Y') }}
                        </p>
                    </div>
                    <div class="flex flex-none items-center gap-5 font-semibold">
                        <a href="{{ $listing->url }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center gap-2 text-brand underline">Pengumuman <x-icon-out /></a>
                        <a href="{{ route('admin.listings.edit', $listing) }}" class="inline-flex min-h-11 items-center text-brand underline">Ubah</a>
                        <form method="POST" action="{{ route('admin.listings.destroy', $listing) }}"
                              onsubmit="return confirm('Hapus lowongan ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="min-h-11 text-red-700 hover:underline">Hapus</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>

        @include('jobs.partials.pagination', ['paginator' => $listings])
    @endif
@endsection
