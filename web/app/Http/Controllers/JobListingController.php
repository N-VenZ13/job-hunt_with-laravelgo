<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobListingIndexRequest;
use App\Models\JobListing;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JobListingController extends Controller
{
    public const PER_PAGE = 20;

    public function index(JobListingIndexRequest $request): View
    {
        $filters = $request->validated();

        $jobs = JobListing::query()
            ->open()
            ->search($filters['q'] ?? null)
            ->location($filters['location'] ?? null)
            ->remoteType($filters['remote'] ?? null)
            ->level($filters['level'] ?? null)
            ->with('sources') // one extra query for the whole page instead of one per row
            // Only the visitor's own tracker row, also in one query for the page.
            ->when($request->user(), fn ($query, $user) => $query->with([
                'applications' => fn ($q) => $q->whereBelongsTo($user),
            ]))
            ->newestFirst()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('jobs.index', [
            'jobs' => $jobs,
            'filters' => $filters,
        ]);
    }

    public function show(Request $request, JobListing $job): View
    {
        // Closed listings stay reachable (old links, tracked jobs); the page
        // says they are closed instead of returning 404.
        $job->load('sources');

        return view('jobs.show', [
            'job' => $job,
            'application' => $request->user()?->jobApplications()->whereBelongsTo($job)->first(),
        ]);
    }
}
