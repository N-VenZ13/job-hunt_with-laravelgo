@extends('layouts.app')

@section('title', 'Ubah alert')

@section('content')
    <div class="mx-auto max-w-xl rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Ubah alert</h1>

        @include('alerts._form', [
            'action' => route('alerts.update', $alert),
            'method' => 'PUT',
            'submitLabel' => 'Simpan perubahan',
        ])
    </div>
@endsection
