<x-mail::message>
# Halo, {{ $user->name }}

Ada lowongan baru yang cocok dengan alert Anda.

@foreach ($sections as $section)
## {{ $section['alert']->summary }}

@foreach ($section['listings']->take($limit) as $listing)
- [{{ $listing->title }}]({{ route('jobs.show', $listing) }})
  {{ $listing->company }} · {{ $listing->location ?? 'Lokasi tidak disebutkan' }}
@endforeach
@if ($section['listings']->count() > $limit)

[Dan {{ $section['listings']->count() - $limit }} lowongan lainnya]({{ route('jobs.index', $section['alert']->listFilters()) }})
@endif

@endforeach
<x-mail::button :url="route('alerts.index')">
Kelola alert
</x-mail::button>

Anda menerima email ini karena menyimpan alert di {{ config('app.name') }}. Alert bisa dinonaktifkan atau dihapus kapan saja di halaman Alert saya.
</x-mail::message>
