{{-- Expects $status (App\Enums\ApplicationStatus). The colour fills up as the
     application moves on. Yellow is left out: it already means "zero years".
     Classes are written out in full so Tailwind finds them. --}}
<span @class([
    'inline-block rounded-md px-2 text-[0.9375rem] font-semibold',
    'bg-soft text-ink' => $status === \App\Enums\ApplicationStatus::Saved,
    'bg-brand-tint text-brand-dark' => $status === \App\Enums\ApplicationStatus::Applied,
    'bg-brand text-white' => $status === \App\Enums\ApplicationStatus::Interview,
    'bg-emerald-700 text-white' => $status === \App\Enums\ApplicationStatus::Offer,
    'text-mute ring-1 ring-inset ring-edge' => $status === \App\Enums\ApplicationStatus::Rejected,
])>{{ $status->label() }}</span>
