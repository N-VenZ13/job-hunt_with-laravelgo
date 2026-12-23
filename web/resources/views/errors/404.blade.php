@extends('layouts.app')

@section('title', 'Halaman tidak ditemukan')

@section('hero')
    <x-error-page code="404" title="Halaman ini tidak ada">
        Alamatnya mungkin salah ketik, atau halamannya sudah dihapus.
    </x-error-page>
@endsection
