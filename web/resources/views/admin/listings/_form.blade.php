{{-- Shared by create and edit. Expects $listing, $action, $submitLabel and optionally $method. --}}
@php
    $today = now(config('app.display_timezone'))->toImmutable();
@endphp
<form method="POST" action="{{ $action }}" class="mt-6 space-y-4">
    @csrf
    @isset($method)
        @method($method)
    @endisset

    <x-form.input name="title" label="Judul" :value="$listing->title" maxlength="150" required
                  placeholder="Misalnya: Junior Web Developer" />
    <x-form.input name="company" label="Perusahaan" :value="$listing->company" maxlength="150" required />
    <x-form.input name="location" label="Lokasi" :value="$listing->location" maxlength="150" required
                  placeholder="Misalnya: Palembang, Indonesia" />

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="remote_type" class="block text-sm font-medium text-slate-700">Tipe kerja</label>
            <select id="remote_type" name="remote_type" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Tidak disebutkan</option>
                @foreach (\App\Models\JobListing::REMOTE_TYPES as $value => $label)
                    <option value="{{ $value }}" @selected(old('remote_type', $listing->remote_type) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('remote_type')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="level" class="block text-sm font-medium text-slate-700">Level</label>
            <select id="level" name="level" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Tidak disebutkan</option>
                @foreach (\App\Models\JobListing::LEVELS as $value => $label)
                    <option value="{{ $value }}" @selected(old('level', $listing->level) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('level')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <x-form.input name="salary" label="Gaji (opsional)" :value="$listing->salary" maxlength="100"
                  placeholder="Misalnya: Rp 5.000.000 - 7.000.000 / bulan" />

    <div>
        <label for="description" class="block text-sm font-medium text-slate-700">Deskripsi</label>
        <textarea id="description" name="description" rows="8" maxlength="10000" required
                  @error('description') aria-invalid="true" aria-describedby="description-error" @enderror
                  class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-sky-500 focus:outline-none">{{ old('description', $listing->description) }}</textarea>
        @error('description')
            <p id="description-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>
        @enderror
        <p class="mt-1 text-xs text-slate-500">
            Tulis ringkasan dengan kata-kata sendiri, jangan menyalin dari situs lowongan lain. Sebutkan teknologi dan lama pengalaman kalau ada.
        </p>
    </div>

    <x-form.input name="url" type="url" label="Tautan pengumuman asli" :value="$listing->url" maxlength="2000" required
                  placeholder="https://" />

    <div>
        <x-form.input name="last_day" type="date" label="Tampil sampai tanggal" :value="$listing->last_day->toDateString()" required
                      :min="$today->toDateString()" :max="$today->addDays(\App\Models\ManualListing::MAX_DAYS)->toDateString()" />
        <p class="mt-1 text-xs text-slate-500">Maksimal {{ \App\Models\ManualListing::MAX_DAYS }} hari dari sekarang.</p>
    </div>

    <div class="flex items-center gap-4">
        <button type="submit" class="rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700">{{ $submitLabel }}</button>
        <a href="{{ route('admin.listings.index') }}" class="text-sm text-slate-500 hover:underline">Batal</a>
    </div>
</form>
