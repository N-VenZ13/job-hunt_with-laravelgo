@props(['number', 'title', 'subtitle', 'muted' => false])

{{-- Listings under one giant number: the years of experience they ask for. --}}
<section {{ $attributes->class('lg:flex lg:gap-16') }}>
    <div class="mb-4 flex items-center gap-4 lg:mb-0 lg:block lg:w-72 lg:flex-none">
        <span aria-hidden="true" class="text-[6.5rem] font-extrabold leading-[0.74] tracking-[-0.07em] lg:-ml-3 lg:block lg:py-6 lg:text-[18rem] {{ $muted ? 'text-[#a9b2d9]' : 'text-brand' }}">{{ $number }}</span>
        <div>
            <h2 class="text-[1.4375rem] font-bold leading-tight tracking-tight lg:text-[1.6875rem]">{{ $title }}</h2>
            <p class="mt-1 text-mute">{{ $subtitle }}</p>
        </div>
    </div>
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</section>
