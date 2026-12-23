<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobListingIndexRequest;
use App\Models\JobListing;
use App\Models\User;
use App\Queries\JobSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JobListingController extends Controller
{
    public const PER_PAGE = 20;

    // Listings shown in each group on the home page, and one step further.
    private const PREVIEW = 5;

    private const NEXT_STEP_PREVIEW = 3;

    // Other listings below a job's description.
    private const SIMILAR = 3;

    public function index(JobListingIndexRequest $request): View
    {
        $search = new JobSearch($request->validated());

        $jobs = $this->forDisplay($search->listings(), $request->user())
            ->when($search->searchesDescriptions(), fn ($query) => $query->titleMatchesFirst($search->filters['q']))
            ->newestFirst()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $counts = $search->countsByYears();
        $isHome = $search->isEmpty() && $jobs->onFirstPage();

        // The home page speaks to someone without experience.
        $years = $search->isEmpty() ? 0 : $search->years();
        $next = $years !== null && $years + 1 < JobSearch::MAX_YEARS ? $years + 1 : null;

        return view('jobs.index', [
            'search' => $search,
            'jobs' => $jobs,
            'tags' => $search->tagOptions(),
            'counts' => $counts,
            'years' => $years,
            'heading' => $search->heading($search->isEmpty() ? $counts[0] : $jobs->total()),
            'reachable' => $isHome && $counts[0] > 0
                ? $this->forDisplay($search->askingFor(0), $request->user())->newestFirst()->limit(self::PREVIEW)->get()
                : null,
            'next' => $next,
            'nextStep' => $next !== null && $counts[$next] > 0 && $jobs->onFirstPage()
                ? $this->forDisplay($search->askingFor($next), $request->user())->newestFirst()->limit(self::NEXT_STEP_PREVIEW)->get()
                : null,
        ]);
    }

    public function show(Request $request, JobListing $job): View
    {
        // Closed listings stay reachable (old links, tracked jobs); the page
        // says they are closed instead of returning 404.
        $job->load(['sources', 'tags']);

        return view('jobs.show', [
            'job' => $job,
            'application' => $request->user()?->jobApplications()->whereBelongsTo($job)->first(),
            'similar' => $job->min_experience_years === null
                ? null
                : $this->forDisplay($job->similar(), $request->user())->limit(self::SIMILAR)->get(),
        ]);
    }

    /**
     * Where the job page sends guests who want to track a job. The route sits
     * behind the auth middleware, which remembers it as the "intended" URL,
     * so after login or registration the user lands back on this job's
     * tracker form. The target is always a job page, never a URL taken from
     * the request, so this cannot be used as an open redirect.
     */
    public function track(JobListing $job): RedirectResponse
    {
        return to_route('jobs.show', $job)->withFragment('tracker');
    }

    /**
     * What a row of the list needs, in one extra query each for the whole
     * page instead of one per row.
     *
     * @param  Builder<JobListing>  $query
     * @return Builder<JobListing>
     */
    private function forDisplay(Builder $query, ?User $user): Builder
    {
        return $query
            ->with(['sources', 'tags'])
            // Only the visitor's own tracker row.
            ->when($user, fn ($q) => $q->with(['applications' => fn ($q) => $q->whereBelongsTo($user)]));
    }
}
