@extends('layouts.app')

@section('title', 'Tidak bisa dilanjutkan')

@section('hero')
    {{-- Policies may give their own reason, e.g. the alert limit. --}}
    <x-error-page code="403" title="Tidak bisa dilanjutkan">
        {{ __($exception->getMessage() ?: 'This action is unauthorized.') }}
        @auth
            <x-slot:actions>
                <x-button :href="route('alerts.index')" variant="on-brand">Alert saya</x-button>
            </x-slot:actions>
        @endauth
    </x-error-page>
@endsection
