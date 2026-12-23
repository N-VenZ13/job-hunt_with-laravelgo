@props(['title', 'subtitle' => null])

{{-- The form comes first in the document, so on phones it is what you see
     first; from lg up the blue panel moves to its left. --}}
<div class="flex flex-1 flex-col lg:grid lg:min-h-[38rem] lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
    <div class="grid place-items-center px-5 py-10 lg:py-14">
        <div class="w-full max-w-[26rem]">
            <h1 class="text-[2.0625rem] font-extrabold leading-tight tracking-[-0.035em]">{{ $title }}</h1>
            @if ($subtitle)
                <p class="mt-2 text-mute">{{ $subtitle }}</p>
            @endif
            <div class="mt-7">{{ $slot }}</div>
        </div>
    </div>

    <div class="-mt-px flex flex-1 flex-col justify-center gap-7 bg-brand px-5 py-10 text-white lg:order-first lg:py-14 lg:pl-[max(2.5rem,calc(50vw-38.75rem))] lg:pr-16">
        <p class="max-w-[14ch] text-balance text-[2.0625rem] font-extrabold leading-[1.12] tracking-[-0.035em] xl:text-[2.875rem]">Semua lowongan developer junior, satu tempat</p>
        <p class="text-lg"><strong class="block">Simpan lowongan</strong> <span class="text-brand-tint">dan catat sudah sampai mana lamarannya</span></p>
        <p class="text-lg"><strong class="block">Pasang alert</strong> <span class="text-brand-tint">dan terima lowongan yang cocok setiap pagi</span></p>
    </div>
</div>
