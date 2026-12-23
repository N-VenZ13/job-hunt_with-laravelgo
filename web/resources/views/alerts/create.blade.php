@extends('layouts.app')

@section('title', 'Tambah alert')

@section('hero')
    <x-page-title subtitle="Lowongan baru yang cocok dikirim ke emailmu setiap pagi">Tambah alert</x-page-title>
@endsection

@section('content')
    <div class="max-w-2xl">
        @include('alerts._form', [
            'action' => route('alerts.store'),
            'submitLabel' => 'Simpan alert',
            'cancelUrl' => route('alerts.index'),
        ])
    </div>
@endsection
