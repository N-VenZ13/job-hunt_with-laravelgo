@extends('layouts.app')

@section('title', 'Verifikasi email')

@section('content')
    <div class="mx-auto max-w-md rounded-lg border border-line bg-white p-6">
        <h1 class="text-xl font-bold text-ink">Verifikasi email</h1>
        <p class="mt-2 text-sm text-mute">
            Kami sudah mengirim tautan verifikasi ke <strong>{{ auth()->user()->email }}</strong>.
            Setelah email terverifikasi, alert lowongan harian bisa kami kirim ke alamat ini.
        </p>

        @include('auth.partials.verification-resend')
    </div>
@endsection
