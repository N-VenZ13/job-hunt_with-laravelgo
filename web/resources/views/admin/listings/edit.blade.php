@extends('layouts.app')

@section('title', 'Ubah lowongan')

@section('hero')
    <x-page-title :subtitle="$listing->title.', '.$listing->company">Ubah lowongan</x-page-title>
@endsection

@section('content')
    <div class="max-w-2xl">
        @include('admin.listings._form', [
            'action' => route('admin.listings.update', $listing),
            'method' => 'PUT',
            'submitLabel' => 'Simpan perubahan',
        ])
    </div>
@endsection
