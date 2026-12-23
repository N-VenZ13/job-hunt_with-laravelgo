@extends('layouts.app')

@section('title', 'Terlalu banyak percobaan')

@section('content')
    {{-- Shown by the throttle middleware, e.g. after five failed logins in a minute. --}}
    <div class="mx-auto max-w-md rounded-lg border border-line bg-white p-6 text-center">
        <h1 class="text-xl font-bold text-ink">Terlalu banyak percobaan</h1>
        <p class="mt-2 text-sm text-mute">Tunggu sekitar satu menit, lalu coba lagi.</p>
        <a href="{{ route('jobs.index') }}" class="mt-6 inline-block text-sm font-medium text-brand hover:underline">Ke daftar lowongan</a>
    </div>
@endsection
