@extends('layouts.app')

@section('title', 'Alert saya')

@section('content')
    <div class="flex items-center justify-between gap-4">
        <h1 class="text-xl font-bold text-slate-900">Alert saya</h1>
        @if ($canCreate)
            <a href="{{ route('alerts.create') }}" class="rounded-md bg-sky-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-sky-700">Tambah alert</a>
        @endif
    </div>
    <p class="mt-1 text-sm text-slate-500">
        Pencarian yang Anda simpan. Maksimal {{ \App\Models\JobAlert::MAX_PER_USER }} alert.
    </p>

    @if (session('status') && session('status') !== 'verification-link-sent')
        <p class="mt-4 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

    @if (! auth()->user()->hasVerifiedEmail())
        <div class="mt-4 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p>
                Email <strong>{{ auth()->user()->email }}</strong> belum diverifikasi.
                Alert tetap tersimpan, tetapi email harian baru dikirim setelah Anda mengklik tautan verifikasi di email kami.
            </p>
            @include('auth.partials.verification-resend')
        </div>
    @elseif (request()->boolean('verified'))
        <p class="mt-4 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">Email terverifikasi. Alert aktif akan dikirim setiap pagi pukul 07.00 WIB.</p>
    @endif

    @if ($alerts->isEmpty())
        <div class="mt-6 rounded-lg border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
            Belum ada alert. Cari lowongan di <a href="{{ route('jobs.index') }}" class="text-sky-700 hover:underline">daftar lowongan</a>,
            lalu pilih "Simpan pencarian ini sebagai alert".
        </div>
    @else
        <ul class="mt-6 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
            @foreach ($alerts as $alert)
                <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900">{{ $alert->summary }}</p>
                        <p class="mt-0.5 text-xs">
                            @if ($alert->is_active)
                                <span class="text-emerald-700">Aktif</span>
                            @else
                                <span class="text-slate-500">Nonaktif</span>
                            @endif
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-4 text-sm">
                        <a href="{{ route('jobs.index', $alert->listFilters()) }}" class="text-sky-700 hover:underline">Lihat lowongan</a>
                        <a href="{{ route('alerts.edit', $alert) }}" class="text-sky-700 hover:underline">Ubah</a>
                        <form method="POST" action="{{ route('alerts.destroy', $alert) }}"
                              onsubmit="return confirm('Hapus alert ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:underline">Hapus</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
