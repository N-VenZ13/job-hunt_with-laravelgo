@extends('layouts.app')

@section('title', 'Buat password baru')

@section('content')
    <div class="mx-auto max-w-md rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Buat password baru</h1>

        <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
            @csrf
            {{-- The token from the emailed link proves the request came from the inbox owner. --}}
            <input type="hidden" name="token" value="{{ $request->route('token') }}">
            <x-form.input name="email" label="Email" type="email" :value="$request->query('email')" autocomplete="email" required />
            <x-form.input name="password" label="Password baru" type="password" autocomplete="new-password" required autofocus />
            <x-form.input name="password_confirmation" label="Ulangi password baru" type="password" autocomplete="new-password" required />

            <button type="submit" class="w-full rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700">Simpan password</button>
        </form>
    </div>
@endsection
