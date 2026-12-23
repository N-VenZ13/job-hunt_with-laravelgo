<x-mail::message>
# Halo, {{ $user->name }}

Ada lowongan baru yang cocok dengan alert kamu.

@foreach ($sections as $section)
## {{ $section['alert']->summary }}

@foreach ($section['listings']->take($limit) as $listing)
- [{{ $listing->title }}]({{ route('jobs.show', $listing) }})
  di {{ $listing->company }}, {{ $listing->location ?? 'lokasi tidak disebutkan' }}
@endforeach
@if ($section['listings']->count() > $limit)

[Dan {{ $section['listings']->count() - $limit }} lowongan lainnya]({{ route('jobs.index', $section['alert']->listFilters()) }})
@endif

@endforeach
<x-mail::button :url="route('alerts.index')">
Kelola alert
</x-mail::button>

Kamu menerima email ini karena menyimpan alert di {{ config('app.name') }}. Alert bisa dinonaktifkan atau dihapus kapan saja di halaman Alert saya.
</x-mail::message>
