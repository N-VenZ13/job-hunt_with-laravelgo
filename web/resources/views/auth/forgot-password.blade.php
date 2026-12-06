@extends('layouts.app')

@section('title', 'Lupa password')

@section('content')
    <div class="mx-auto max-w-md rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Lupa password</h1>
        <p class="mt-1 text-sm text-slate-500">Masukkan email akun Anda. Jika terdaftar, kami kirim tautan untuk membuat password baru.</p>

        @if (session('status'))
            <p class="mt-4 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
            @csrf
            <x-form.input name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <button type="submit" class="w-full rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700">Kirim tautan reset</button>
        </form>

        <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="text-sky-700 hover:underline">Kembali ke halaman masuk</a></p>
    </div>
@endsection
