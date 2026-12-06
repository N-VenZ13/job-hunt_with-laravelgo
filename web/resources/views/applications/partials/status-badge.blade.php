{{-- Expects $status (App\Enums\ApplicationStatus). Classes are written out in full so Tailwind finds them. --}}
<span @class([
    'inline-block rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-slate-100 text-slate-700' => $status === \App\Enums\ApplicationStatus::Saved,
    'bg-sky-100 text-sky-800' => $status === \App\Enums\ApplicationStatus::Applied,
    'bg-violet-100 text-violet-800' => $status === \App\Enums\ApplicationStatus::Interview,
    'bg-emerald-100 text-emerald-800' => $status === \App\Enums\ApplicationStatus::Offer,
    'bg-rose-100 text-rose-800' => $status === \App\Enums\ApplicationStatus::Rejected,
])>{{ $status->label() }}</span>
