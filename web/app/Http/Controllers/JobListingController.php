<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobListingIndexRequest;
use App\Models\JobListing;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JobListingController extends Controller
{
    public const PER_PAGE = 20;

    public function index(JobListingIndexRequest $request): View
    {
        $filters = $request->validated();
        $term = $filters['q'] ?? null;
        $inDescription = filled($term) && ($filters['in_description'] ?? false);

        $jobs = JobListing::query()
            ->open()
            ->search($term, $inDescription)
            ->location($filters['location'] ?? null)
            ->remoteType($filters['remote'] ?? null)
            ->level($filters['level'] ?? null)
            ->tagged($filters['tag'] ?? null)
            ->with(['sources', 'tags']) // one extra query each for the whole page instead of one per row
            // Only the visitor's own tracker row, also in one query for the page.
            ->when($request->user(), fn ($query, $user) => $query->with([
                'applications' => fn ($q) => $q->whereBelongsTo($user),
            ]))
            ->when($inDescription, fn ($query) => $query->titleMatchesFirst($term))
            ->newestFirst()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('jobs.index', [
            'jobs' => $jobs,
            'filters' => $filters,
            'inDescription' => $inDescription,
            'tags' => $this->tagOptions($filters['tag'] ?? null),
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
     * Only tags that lead to at least one open listing, plus the one in use,
     * so the form still shows it after its last listing closed.
     *
     * @return Collection<int, Tag>
     */
    private function tagOptions(?string $current): Collection
    {
        return Tag::query()
            ->whereHas('jobListings', fn ($q) => $q->open())
            ->when($current, fn ($q) => $q->orWhere('slug', $current))
            ->orderBy('name')
            ->get(['id', 'slug', 'name']);
    }
}
