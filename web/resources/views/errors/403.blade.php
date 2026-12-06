@extends('layouts.app')

@section('title', 'Tidak bisa dilanjutkan')

@section('content')
    {{-- Policies may give their own reason, e.g. the alert limit. --}}
    <div class="mx-auto max-w-md rounded-lg border border-slate-200 bg-white p-6 text-center">
        <h1 class="text-xl font-bold text-slate-900">Tidak bisa dilanjutkan</h1>
        <p class="mt-2 text-sm text-slate-600">{{ __($exception->getMessage() ?: 'This action is unauthorized.') }}</p>
        <div class="mt-6 flex justify-center gap-6 text-sm font-medium">
            @auth
                <a href="{{ route('alerts.index') }}" class="text-sky-700 hover:underline">Alert saya</a>
            @endauth
            <a href="{{ route('jobs.index') }}" class="text-sky-700 hover:underline">Ke daftar lowongan</a>
        </div>
    </div>
@endsection
