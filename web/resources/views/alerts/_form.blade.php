{{-- Shared by index, create and edit. Expects $alert, $tags, $action, $submitLabel
     and optionally $method and $cancelUrl. --}}
<form method="POST" action="{{ $action }}" class="space-y-5">
    @csrf
    @isset($method)
        @method($method)
    @endisset

    @error('filters')
        <x-notice tone="error" role="alert" tabindex="-1" class="outline-none">{{ $message }}</x-notice>
    @enderror

    <x-form.input name="keyword" label="Kata kunci" :value="$alert->keyword" maxlength="100"
                  placeholder="Judul atau perusahaan, misalnya Backend" />
    <x-form.input name="location" label="Lokasi" :value="$alert->location" maxlength="100"
                  placeholder="Kota atau negara, misalnya Palembang" />

    <x-form.select name="experience" label="Pengalaman" :value="$alert->experience"
                   :options="array_map(ucfirst(...), \App\Queries\JobSearch::experienceChoices())"
                   hint="Lowongan yang meminta sebanyak ini atau kurang." />

    <div class="grid gap-5 sm:grid-cols-3">
        <x-form.select name="level" label="Level" :value="$alert->level" :options="\App\Models\JobListing::LEVELS" />
        <x-form.select name="remote_type" label="Tipe kerja" :value="$alert->remote_type" :options="\App\Models\JobListing::REMOTE_TYPES" />
        <x-form.select name="tag_id" label="Teknologi" :value="$alert->tag_id" :options="$tags->pluck('name', 'id')" />
    </div>
    <p class="text-mute">Isi minimal satu. Yang dikosongkan berarti semua.</p>

    {{-- An unticked checkbox is not sent at all, so after a failed validation
         old() would fall back to the saved value and tick it again. The hidden
         "0" makes sure the field is always sent; a ticked box overrides it. --}}
    <input type="hidden" name="is_active" value="0">
    <label class="flex min-h-11 items-center gap-2.5">
        <input type="checkbox" name="is_active" value="1" class="size-4.5 flex-none accent-brand"
               @checked(old('is_active', $alert->is_active))>
        Kirim lewat email setiap pagi
    </label>

    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
        <x-button>{{ $submitLabel }}</x-button>
        @isset($cancelUrl)
            <a href="{{ $cancelUrl }}" class="inline-flex min-h-11 items-center font-semibold text-mute hover:underline">Batal</a>
        @endisset
    </div>
</form>
