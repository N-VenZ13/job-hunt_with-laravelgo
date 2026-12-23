@extends('layouts.app')

@section('title', 'Buat password baru')

@section('full')
    <x-auth-page title="Buat password baru">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
            @csrf
            {{-- The token from the emailed link proves the request came from the inbox owner. --}}
            <input type="hidden" name="token" value="{{ $request->route('token') }}">
            <x-form.input name="email" label="Email" type="email" :value="$request->query('email')" autocomplete="email" required />
            <x-form.input name="password" label="Password baru" type="password" autocomplete="new-password" required autofocus />
            <x-form.input name="password_confirmation" label="Ulangi password baru" type="password" autocomplete="new-password" required />
            <x-button class="w-full">Simpan password</x-button>
        </form>
    </x-auth-page>
@endsection
