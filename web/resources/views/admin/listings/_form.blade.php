{{-- Shared by create and edit. Expects $listing, $action, $submitLabel and optionally $method. --}}
@php
    $today = now(config('app.display_timezone'))->toImmutable();
@endphp
<form method="POST" action="{{ $action }}" class="space-y-5">
    @csrf
    @isset($method)
        @method($method)
    @endisset

    <x-form.input name="title" label="Judul" :value="$listing->title" maxlength="150" required
                  placeholder="Misalnya: Junior Web Developer" />
    <x-form.input name="company" label="Perusahaan" :value="$listing->company" maxlength="150" required />
    <x-form.input name="location" label="Lokasi" :value="$listing->location" maxlength="150" required
                  placeholder="Misalnya: Palembang, Indonesia" />

    <div class="grid gap-5 sm:grid-cols-2">
        <x-form.select name="remote_type" label="Tipe kerja" :value="$listing->remote_type" :options="\App\Models\JobListing::REMOTE_TYPES" empty="Tidak disebutkan" />
        <x-form.select name="level" label="Level" :value="$listing->level" :options="\App\Models\JobListing::LEVELS" empty="Tidak disebutkan" />
    </div>

    <x-form.input name="salary" label="Gaji (opsional)" :value="$listing->salary" maxlength="100"
                  placeholder="Misalnya: Rp 5.000.000 - 7.000.000 / bulan" />
    <x-form.textarea name="description" label="Deskripsi" :value="$listing->description" rows="8" maxlength="10000" required
                     hint="Tulis ringkasan dengan kata-kata sendiri, jangan menyalin dari situs lowongan lain. Sebutkan teknologi dan lama pengalaman kalau ada." />
    <x-form.input name="url" type="url" label="Tautan pengumuman asli" :value="$listing->url" maxlength="2000" required
                  placeholder="https://" />
    <x-form.input name="last_day" type="date" label="Tampil sampai tanggal" :value="$listing->last_day->toDateString()" required
                  :min="$today->toDateString()" :max="$today->addDays(\App\Models\ManualListing::MAX_DAYS)->toDateString()"
                  :hint="'Maksimal '.\App\Models\ManualListing::MAX_DAYS.' hari dari sekarang.'" />

    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
        <x-button>{{ $submitLabel }}</x-button>
        <a href="{{ route('admin.listings.index') }}" class="inline-flex min-h-11 items-center font-semibold text-mute hover:underline">Batal</a>
    </div>
</form>
