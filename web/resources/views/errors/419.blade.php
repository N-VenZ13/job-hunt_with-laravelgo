@extends('layouts.app')

@section('title', 'Halaman kedaluwarsa')

@section('hero')
    {{-- The CSRF token is gone, usually because the form was left open too long. --}}
    <x-error-page code="419" title="Halaman ini sudah kedaluwarsa">
        Formulirnya terbuka terlalu lama. Kembali ke halaman sebelumnya, muat ulang, lalu kirim lagi.
    </x-error-page>
@endsection
