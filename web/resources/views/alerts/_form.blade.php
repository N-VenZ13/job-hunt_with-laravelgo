{{-- Shared by create and edit. Expects $alert, $tags, $action, $submitLabel and optionally $method. --}}
<form method="POST" action="{{ $action }}" class="mt-6 space-y-4">
    @csrf
    @isset($method)
        @method($method)
    @endisset

    @error('filters')
        <p class="rounded-md bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</p>
    @enderror

    <x-form.input name="keyword" label="Kata kunci" :value="$alert->keyword" maxlength="100"
                  placeholder="Judul atau perusahaan, misalnya Backend" />
    <x-form.input name="location" label="Lokasi" :value="$alert->location" maxlength="100"
                  placeholder="Kota atau negara, misalnya Palembang" />

    <div class="grid gap-4 sm:grid-cols-3">
        <div>
            <label for="remote_type" class="block text-sm font-medium text-slate-700">Tipe kerja</label>
            <select id="remote_type" name="remote_type" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach (\App\Models\JobListing::REMOTE_TYPES as $value => $label)
                    <option value="{{ $value }}" @selected(old('remote_type', $alert->remote_type) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('remote_type')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="level" class="block text-sm font-medium text-slate-700">Level</label>
            <select id="level" name="level" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach (\App\Models\JobListing::LEVELS as $value => $label)
                    <option value="{{ $value }}" @selected(old('level', $alert->level) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('level')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="tag_id" class="block text-sm font-medium text-slate-700">Teknologi</label>
            <select id="tag_id" name="tag_id" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach ($tags as $tag)
                    {{-- Loose on purpose: old() gives back a string, the model an integer. --}}
                    <option value="{{ $tag->id }}" @selected(old('tag_id', $alert->tag_id) == $tag->id)>{{ $tag->name }}</option>
                @endforeach
            </select>
            @error('tag_id')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
    </div>

    {{-- An unticked checkbox is not sent at all, so after a failed validation
         old() would fall back to the saved value and tick it again. The hidden
         "0" makes sure the field is always sent; a ticked box overrides it. --}}
    <input type="hidden" name="is_active" value="0">
    <label class="flex items-center gap-2 text-sm text-slate-700">
        <input type="checkbox" name="is_active" value="1" class="rounded border-slate-300"
               @checked(old('is_active', $alert->is_active))>
        Aktif (ikut dikirim di email harian)
    </label>

    <p class="text-xs text-slate-500">Isi minimal satu. Isian yang dikosongkan berarti "semua".</p>

    <div class="flex items-center gap-4">
        <button type="submit" class="rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700">{{ $submitLabel }}</button>
        <a href="{{ route('alerts.index') }}" class="text-sm text-slate-500 hover:underline">Batal</a>
    </div>
</form>
