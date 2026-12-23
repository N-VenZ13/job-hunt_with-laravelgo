@extends('layouts.app')

@section('title', 'Daftar')

@section('full')
    <x-auth-page title="Buat akun">
        {{-- Fortify handles POST /register using App\Actions\Fortify\CreateNewUser. --}}
        <form method="POST" action="{{ route('register') }}" class="space-y-5">
            @csrf
            <x-form.input name="name" label="Nama" autocomplete="name" required autofocus />
            <x-form.input name="email" label="Email" type="email" autocomplete="email" required />
            <x-form.input name="password" label="Password" type="password" autocomplete="new-password" required />
            <x-form.input name="password_confirmation" label="Ulangi password" type="password" autocomplete="new-password" required />
            <x-button class="w-full">Daftar</x-button>
        </form>

        <p class="mt-4 font-semibold text-brand"><a href="{{ route('login') }}" class="inline-flex min-h-11 items-center underline">Sudah punya akun? Masuk</a></p>
    </x-auth-page>
@endsection
