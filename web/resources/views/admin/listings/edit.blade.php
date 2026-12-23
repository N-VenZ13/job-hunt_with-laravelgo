@extends('layouts.app')

@section('title', 'Ubah lowongan')

@section('content')
    <div class="mx-auto max-w-xl rounded-lg border border-line bg-white p-6">
        <h1 class="text-xl font-bold text-ink">Ubah lowongan</h1>

        @include('admin.listings._form', [
            'action' => route('admin.listings.update', $listing),
            'method' => 'PUT',
            'submitLabel' => 'Simpan perubahan',
        ])
    </div>
@endsection
