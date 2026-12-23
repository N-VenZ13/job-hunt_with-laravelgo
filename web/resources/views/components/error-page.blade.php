@props(['code', 'title'])

{{-- Only the band changes per error; a zero in the code is the logo's zero. --}}
<div class="flex flex-col-reverse justify-between gap-x-16 gap-y-8 lg:flex-row lg:items-end">
    <div class="min-w-0">
        <h1 class="text-balance text-[2.0625rem] font-extrabold leading-[1.1] tracking-[-0.035em] sm:text-[2.75rem] xl:text-[3.375rem]">{{ $title }}</h1>
        <p class="mt-3 max-w-[52ch] text-lg text-brand-tint">{{ $slot }}</p>
        <div class="mt-7 flex flex-wrap gap-3">
            @isset($actions)
                {{ $actions }}
            @endisset
            <x-button :href="route('jobs.index')" variant="on-brand">Ke daftar lowongan</x-button>
        </div>
    </div>
    <p aria-hidden="true" class="flex-none text-[7rem] font-extrabold leading-[0.8] tracking-[-0.03em] lg:text-[15rem]">
        @foreach (str_split((string) $code) as $digit)<span @class(['text-sun' => $digit === '0'])>{{ $digit }}</span>@endforeach
    </p>
</div>
