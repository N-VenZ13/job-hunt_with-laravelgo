@extends('layouts.app')

@section('title', 'Lupa password')

@section('full')
    <x-auth-page title="Lupa password" subtitle="Masukkan email akunmu. Jika terdaftar, kami kirim tautan untuk membuat password baru.">
        @if (session('status'))
            <x-notice>{{ session('status') }}</x-notice>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
            @csrf
            <x-form.input name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <x-button class="w-full">Kirim tautan reset</x-button>
        </form>

        <p class="mt-4 font-semibold text-brand"><a href="{{ route('login') }}" class="inline-flex min-h-11 items-center underline">Kembali ke halaman masuk</a></p>
    </x-auth-page>
@endsection
