<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@hasSection('title')@yield('title') · @endif{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto max-w-4xl px-4 py-5">
            <a href="{{ route('jobs.index') }}" class="text-xl font-bold text-slate-900">{{ config('app.name') }}</a>
            <p class="mt-1 text-sm text-slate-500">Lowongan developer dari banyak sumber, dalam satu tempat.</p>
        </div>
    </header>

    <main class="mx-auto max-w-4xl px-4 py-8">
        @yield('content')
    </main>

    <footer class="mx-auto max-w-4xl px-4 pb-10 text-xs text-slate-500">
        Data diambil dari sumber lowongan yang terbuka. Setiap lowongan menyebut sumbernya dan menautkan ke halaman aslinya.
    </footer>
</body>
</html>
