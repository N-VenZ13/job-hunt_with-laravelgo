@extends('layouts.app')

@section('title', 'Masuk')

@section('full')
    <x-auth-page title="Masuk">
        @if (session('status'))
            <x-notice>{{ session('status') }}</x-notice>
        @endif

        {{-- Fortify handles POST /login: credentials, session, and the login rate limit. --}}
        <form method="POST" action="{{ route('login') }}" class="space-y-5">
            @csrf
            <x-form.input name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <x-form.input name="password" label="Password" type="password" autocomplete="current-password" required />
            <label class="flex min-h-11 items-center gap-2.5">
                <input type="checkbox" name="remember" class="size-4.5 accent-brand"> Tetap masuk di perangkat ini
            </label>
            <x-button class="w-full">Masuk</x-button>
        </form>

        <div class="mt-4 flex flex-wrap gap-x-6 font-semibold text-brand">
            <a href="{{ route('password.request') }}" class="inline-flex min-h-11 items-center underline">Lupa password?</a>
            <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center underline">Belum punya akun? Daftar</a>
        </div>
    </x-auth-page>
@endsection
