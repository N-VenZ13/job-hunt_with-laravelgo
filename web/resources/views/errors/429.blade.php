@extends('layouts.app')

@section('title', 'Terlalu banyak percobaan')

@section('content')
    {{-- Shown by the throttle middleware, e.g. after five failed logins in a minute. --}}
    <div class="mx-auto max-w-md rounded-lg border border-slate-200 bg-white p-6 text-center">
        <h1 class="text-xl font-bold text-slate-900">Terlalu banyak percobaan</h1>
        <p class="mt-2 text-sm text-slate-600">Tunggu sekitar satu menit, lalu coba lagi.</p>
        <a href="{{ route('jobs.index') }}" class="mt-6 inline-block text-sm font-medium text-sky-700 hover:underline">Ke daftar lowongan</a>
    </div>
@endsection
