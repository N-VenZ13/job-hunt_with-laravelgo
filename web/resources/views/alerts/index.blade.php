@extends('layouts.app')

@section('title', 'Alert saya')

@section('hero')
    <x-page-title subtitle="Lowongan baru yang cocok dikirim ke emailmu setiap pagi">Alert saya</x-page-title>
@endsection

@section('content')
    @if (session('status') && session('status') !== 'verification-link-sent')
        <x-notice>{{ session('status') }}</x-notice>
    @endif

    @if (! auth()->user()->hasVerifiedEmail())
        <x-notice tone="warning">
            <p>
                Email <strong>{{ auth()->user()->email }}</strong> belum diverifikasi.
                Alert tetap tersimpan, tetapi email harian baru dikirim setelah kamu mengklik tautan verifikasi di email kami.
            </p>
            @include('auth.partials.verification-resend')
        </x-notice>
    @elseif (request()->boolean('verified'))
        <x-notice>Email terverifikasi. Alert aktif akan dikirim setiap pagi pukul 07.00 WIB.</x-notice>
    @endif

    <div class="grid gap-x-16 gap-y-12 lg:grid-cols-[minmax(0,1fr)_minmax(0,30rem)] lg:items-start">
        <section>
            <h2 class="mb-3 text-xl font-bold tracking-tight">{{ $alerts->count() }} dari {{ \App\Models\JobAlert::MAX_PER_USER }} alert terpakai</h2>
            @if ($alerts->isEmpty())
                <p class="border-t border-line pt-4 text-mute">
                    Belum ada alert. Isi formulir di halaman ini, atau cari di
                    <a href="{{ route('jobs.index') }}" class="font-semibold text-brand underline">daftar lowongan</a>
                    lalu pilih "Simpan pencarian ini sebagai alert".
                </p>
            @else
                <ul>
                    @foreach ($alerts as $alert)
                        <li class="flex flex-col gap-x-6 border-t border-line py-4 sm:flex-row sm:items-center sm:justify-between lg:flex-col lg:items-start xl:flex-row xl:items-center">
                            <div class="min-w-0">
                                <p class="text-lg font-bold leading-snug tracking-tight">{{ $alert->summary }}</p>
                                <p class="mt-0.5 text-mute">{{ $alert->is_active ? 'Dikirim setiap pagi, 07.00 WIB' : 'Dijeda' }}</p>
                            </div>
                            <div class="flex flex-none items-center gap-5 font-semibold">
                                <a href="{{ route('jobs.index', $alert->listFilters()) }}" class="inline-flex min-h-11 items-center text-brand underline">Lihat lowongan</a>
                                <a href="{{ route('alerts.edit', $alert) }}" class="inline-flex min-h-11 items-center text-brand underline">Ubah</a>
                                <form method="POST" action="{{ route('alerts.destroy', $alert) }}"
                                      onsubmit="return confirm('Hapus alert ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="min-h-11 text-red-700 hover:underline">Hapus</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($canCreate)
            <section class="rounded-2xl bg-soft p-6 sm:p-7">
                <h2 class="mb-5 text-xl font-bold tracking-tight">Alert baru</h2>
                @include('alerts._form', [
                    'alert' => new \App\Models\JobAlert,
                    'action' => route('alerts.store'),
                    'submitLabel' => 'Simpan alert',
                ])
            </section>
        @endif
    </div>
@endsection
