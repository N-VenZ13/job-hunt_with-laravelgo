{{-- "unknown" is left out on purpose: no badge is better than a guess. --}}
<div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[0.9375rem] font-semibold">
    @if ($job->experience_label && ! ($hideExperience ?? false))
        <span @class(['rounded-md bg-sun px-2' => $job->min_experience_years === 0])>{{ $job->experience_label }}</span>
    @endif
    @isset(\App\Models\JobListing::LEVELS[$job->level])
        <span>{{ \App\Models\JobListing::LEVELS[$job->level] }}</span>
    @endisset
    @isset(\App\Models\JobListing::REMOTE_TYPES[$job->remote_type])
        <span>{{ \App\Models\JobListing::REMOTE_TYPES[$job->remote_type] }}</span>
    @endisset
    @if ($job->salary_label)
        <span>{{ $job->salary_label }}</span>
    @endif
</div>
