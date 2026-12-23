@extends('layouts.app')

@section('title', 'Verifikasi email')

@section('full')
    <x-auth-page title="Verifikasi email">
        <p>
            Kami sudah mengirim tautan verifikasi ke <strong>{{ auth()->user()->email }}</strong>.
            Setelah email terverifikasi, alert lowongan harian bisa kami kirim ke alamat ini.
        </p>

        @include('auth.partials.verification-resend')
    </x-auth-page>
@endsection
