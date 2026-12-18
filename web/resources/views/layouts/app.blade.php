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
        <div class="mx-auto flex max-w-4xl flex-col gap-4 px-4 py-5 md:flex-row md:items-start md:justify-between">
            <div>
                <a href="{{ route('jobs.index') }}" class="text-xl font-bold text-slate-900">{{ config('app.name') }}</a>
                <p class="mt-1 text-sm text-slate-500">Lowongan developer dari banyak sumber, dalam satu tempat.</p>
            </div>
            <nav class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm md:shrink-0">
                <a href="{{ route('stats') }}" class="text-sky-700 hover:underline">Statistik</a>
                @auth
                    @can('viewAny', \App\Models\ManualListing::class)
                        <a href="{{ route('admin.listings.index') }}" class="text-sky-700 hover:underline">Kelola lowongan</a>
                    @endcan
                    <a href="{{ route('applications.index') }}" class="text-sky-700 hover:underline">Lamaran saya</a>
                    <a href="{{ route('alerts.index') }}" class="text-sky-700 hover:underline">Alert saya</a>
                    <span class="text-slate-600">{{ auth()->user()->name }}</span>
                    {{-- Logout is a POST with a CSRF token, so another site cannot log users out with a link. --}}
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-sky-700 hover:underline">Keluar</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="text-sky-700 hover:underline">Masuk</a>
                    <a href="{{ route('register') }}" class="rounded-md bg-sky-600 px-3 py-1.5 font-semibold text-white hover:bg-sky-700">Daftar</a>
                @endauth
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-4xl px-4 py-8">
        @yield('content')
    </main>

    <footer class="mx-auto max-w-4xl px-4 pb-10 text-xs text-slate-500">
        Data diambil dari sumber lowongan yang terbuka. Setiap lowongan menyebut sumbernya dan menautkan ke halaman aslinya.
        <a href="{{ route('status') }}" class="text-sky-700 hover:underline">Status sumber</a>
    </footer>
</body>
</html>
