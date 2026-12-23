@extends('layouts.app')

@section('title', 'Ubah alert')

@section('hero')
    <x-page-title :subtitle="$alert->summary">Ubah alert</x-page-title>
@endsection

@section('content')
    <div class="max-w-2xl">
        @include('alerts._form', [
            'action' => route('alerts.update', $alert),
            'method' => 'PUT',
            'submitLabel' => 'Simpan perubahan',
            'cancelUrl' => route('alerts.index'),
        ])
    </div>
@endsection
