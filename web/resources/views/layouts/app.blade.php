<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@hasSection('title')@yield('title') · @endif{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-white text-ink antialiased">
    <header class="bg-brand text-white">
        <div class="mx-auto flex max-w-[82.5rem] items-center gap-6 px-5 py-3 md:px-10">
            <x-logo />

            {{-- On phones the menu is a native popover: the browser handles opening,
                 closing with Esc or a tap outside, and focus. From md up the same
                 element is a plain row, so the links exist only once. --}}
            <button type="button" popovertarget="menu" class="ml-auto flex min-h-11 items-center gap-2 font-semibold md:hidden">
                <svg viewBox="0 0 18 18" class="size-5" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2.5 5h13M2.5 9h13M2.5 13h13" /></svg>
                Menu
            </button>
            <nav id="menu" popover aria-label="Utama"
                 class="inset-x-0 top-0 w-full max-w-none bg-brand-dark px-5 py-4 text-white backdrop:bg-ink/50 md:static md:ml-auto md:flex md:w-auto md:flex-wrap md:items-center md:justify-end md:gap-x-6 md:overflow-visible md:bg-transparent md:p-0">
                <button type="button" popovertarget="menu" popovertargetaction="hide" class="float-right min-h-11 font-semibold underline underline-offset-4 md:hidden">Tutup</button>
                <x-nav-link :href="route('stats')">Statistik</x-nav-link>
                @auth
                    @can('viewAny', \App\Models\ManualListing::class)
                        <x-nav-link :href="route('admin.listings.index')">Kelola lowongan</x-nav-link>
                    @endcan
                    <x-nav-link :href="route('applications.index')">Lamaran saya</x-nav-link>
                    <x-nav-link :href="route('alerts.index')">Alert saya</x-nav-link>
                    <span class="flex min-h-11 items-center text-brand-tint">{{ auth()->user()->name }}</span>
                    {{-- Logout is a POST with a CSRF token, so another site cannot log users out with a link. --}}
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex min-h-11 items-center font-semibold decoration-2 underline-offset-8 hover:underline">Keluar</button>
                    </form>
                @else
                    <x-nav-link :href="route('login')">Masuk</x-nav-link>
                    <a href="{{ route('register') }}" class="mt-2 inline-flex min-h-11 items-center rounded-full bg-white px-5 font-semibold text-brand hover:bg-soft md:mt-0">Daftar</a>
                @endauth
            </nav>
        </div>
        @hasSection('hero')
            <div class="mx-auto max-w-[82.5rem] px-5 pb-8 pt-4 md:px-10 md:pb-10 lg:pt-7">@yield('hero')</div>
        @endif
    </header>

    @hasSection('full')
        <main class="flex flex-1 flex-col">@yield('full')</main>
    @else
        <main class="mx-auto w-full max-w-[82.5rem] flex-1 px-5 py-8 md:px-10">@yield('content')</main>
    @endif

    <footer class="border-t border-line">
        <div class="mx-auto flex max-w-[82.5rem] flex-wrap gap-x-7 gap-y-2 px-5 py-6 text-[0.9375rem] text-mute md:px-10">
            <p>Setiap lowongan menyebut sumbernya dan menautkan ke halaman aslinya.</p>
            <a href="{{ route('status') }}" class="font-semibold text-brand underline">Status sumber</a>
        </div>
    </footer>
</body>
</html>
