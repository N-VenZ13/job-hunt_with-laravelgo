@props(['subtitle' => null])

{{-- Heading of the blue band. The slot "aside" sits on the right: a button or a few numbers. --}}
<div class="flex flex-col gap-x-16 gap-y-6 lg:flex-row lg:items-end lg:justify-between">
    <div class="min-w-0">
        <h1 class="text-balance text-[2.0625rem] font-extrabold leading-[1.1] tracking-[-0.035em] sm:text-[2.75rem] xl:text-[3.375rem]">{{ $slot }}</h1>
        @if ($subtitle)
            <p class="mt-3 max-w-[60ch] text-lg text-brand-tint">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($aside)
        <div class="flex-none">{{ $aside }}</div>
    @endisset
</div>
