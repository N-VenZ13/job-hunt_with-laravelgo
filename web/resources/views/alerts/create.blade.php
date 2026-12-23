@extends('layouts.app')

@section('title', 'Tambah alert')

@section('content')
    <div class="mx-auto max-w-xl rounded-lg border border-line bg-white p-6">
        <h1 class="text-xl font-bold text-ink">Tambah alert</h1>
        <p class="mt-1 text-sm text-mute">Lowongan baru yang cocok akan dikirim ke email Anda setiap pagi.</p>

        @include('alerts._form', [
            'action' => route('alerts.store'),
            'submitLabel' => 'Simpan alert',
        ])
    </div>
@endsection
