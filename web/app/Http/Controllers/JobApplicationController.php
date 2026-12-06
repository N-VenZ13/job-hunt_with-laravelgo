<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStatus;
use App\Http\Requests\StoreJobApplicationRequest;
use App\Http\Requests\UpdateJobApplicationRequest;
use App\Models\JobApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class JobApplicationController extends Controller implements HasMiddleware
{
    public const PER_PAGE = 20;

    public static function middleware(): array
    {
        return [
            new Middleware('can:update,application', only: ['update']),
            new Middleware('can:delete,application', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        // An unknown ?status= value simply shows everything.
        $status = ApplicationStatus::tryFrom($request->string('status')->toString());

        $applications = $user->jobApplications()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->with('jobListing') // one query for the page instead of one per row
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Number per status for the tabs, in a single grouped query.
        $counts = $user->jobApplications()
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('applications.index', [
            'applications' => $applications,
            'counts' => $counts,
            'currentStatus' => $status,
        ]);
    }

    /**
     * Idempotent: saving a job that is already tracked keeps the existing row
     * and its status. firstOrCreate falls back to a lookup if a parallel
     * request inserted the row first (the unique index rejects the second).
     */
    public function store(StoreJobApplicationRequest $request): RedirectResponse
    {
        $application = $request->user()->jobApplications()->firstOrCreate([
            'job_listing_id' => $request->validated('job_listing_id'),
        ]);

        return back()->with('status', $application->wasRecentlyCreated
            ? 'Lowongan disimpan ke tracker.'
            : 'Lowongan ini sudah ada di tracker Anda.');
    }

    public function update(UpdateJobApplicationRequest $request, JobApplication $application): RedirectResponse
    {
        $application->update($request->validated());

        return back()->with('status', 'Status lamaran diperbarui.');
    }

    public function destroy(JobApplication $application): RedirectResponse
    {
        $application->delete();

        return back()->with('status', 'Lowongan dihapus dari tracker.');
    }
}
