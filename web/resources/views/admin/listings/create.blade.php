@extends('layouts.app')

@section('title', 'Tambah lowongan')

@section('hero')
    <x-page-title>Tambah lowongan</x-page-title>
@endsection

@section('content')
    <div class="max-w-2xl">
        @include('admin.listings._form', [
            'action' => route('admin.listings.store'),
            'submitLabel' => 'Simpan lowongan',
        ])
    </div>
@endsection
