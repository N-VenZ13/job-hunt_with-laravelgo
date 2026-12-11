{{-- "unknown" is left out on purpose: no badge is better than a guess. --}}
<div class="flex flex-wrap items-center gap-2 text-xs">
    @isset(\App\Models\JobListing::REMOTE_TYPES[$job->remote_type])
        <span class="rounded-full bg-sky-50 px-2 py-0.5 font-medium text-sky-700">{{ \App\Models\JobListing::REMOTE_TYPES[$job->remote_type] }}</span>
    @endisset
    @isset(\App\Models\JobListing::LEVELS[$job->level])
        <span class="rounded-full bg-amber-50 px-2 py-0.5 font-medium text-amber-700">{{ \App\Models\JobListing::LEVELS[$job->level] }}</span>
    @endisset
    @if ($job->experience_label)
        <span class="rounded-full bg-violet-50 px-2 py-0.5 font-medium text-violet-700">{{ $job->experience_label }}</span>
    @endif
    @if ($job->salary_label)
        <span class="rounded-full bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700">{{ $job->salary_label }}</span>
    @endif
</div>
