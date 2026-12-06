@extends('layouts.app')

@section('title', 'Daftar')

@section('content')
    <div class="mx-auto max-w-md rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Buat akun</h1>
        <p class="mt-1 text-sm text-slate-500">Simpan lowongan, catat status lamaran, dan terima email saat ada lowongan yang cocok.</p>

        {{-- Fortify handles POST /register using App\Actions\Fortify\CreateNewUser. --}}
        <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-4">
            @csrf
            <x-form.input name="name" label="Nama" autocomplete="name" required autofocus />
            <x-form.input name="email" label="Email" type="email" autocomplete="email" required />
            <x-form.input name="password" label="Password" type="password" autocomplete="new-password" required />
            <x-form.input name="password_confirmation" label="Ulangi password" type="password" autocomplete="new-password" required />

            <button type="submit" class="w-full rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700">Daftar</button>
        </form>

        <p class="mt-6 text-center text-sm text-slate-600">
            Sudah punya akun? <a href="{{ route('login') }}" class="font-medium text-sky-700 hover:underline">Masuk</a>
        </p>
    </div>
@endsection
