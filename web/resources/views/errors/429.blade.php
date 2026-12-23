@extends('layouts.app')

@section('title', 'Terlalu banyak percobaan')

@section('hero')
    {{-- Shown by the throttle middleware, e.g. after five failed logins in a minute. --}}
    <x-error-page code="429" title="Terlalu banyak percobaan">
        Tunggu sekitar satu menit, lalu coba lagi.
    </x-error-page>
@endsection
