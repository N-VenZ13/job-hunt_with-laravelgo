@extends('layouts.app')

@section('title', 'Masuk')

@section('content')
    <div class="mx-auto max-w-md rounded-lg border border-line bg-white p-6">
        <h1 class="text-xl font-bold text-ink">Masuk</h1>

        @if (session('status'))
            <p class="mt-4 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif

        {{-- Fortify handles POST /login: credentials, session, and the login rate limit. --}}
        <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4">
            @csrf
            <x-form.input name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <x-form.input name="password" label="Password" type="password" autocomplete="current-password" required />

            <div class="flex items-center justify-between text-sm">
                <label class="flex items-center gap-2 text-mute">
                    <input type="checkbox" name="remember" class="rounded border-edge"> Ingat saya
                </label>
                <a href="{{ route('password.request') }}" class="text-brand hover:underline">Lupa password?</a>
            </div>

            <button type="submit" class="w-full rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Masuk</button>
        </form>

        <p class="mt-6 text-center text-sm text-mute">
            Belum punya akun? <a href="{{ route('register') }}" class="font-medium text-brand hover:underline">Daftar</a>
        </p>
    </div>
@endsection
