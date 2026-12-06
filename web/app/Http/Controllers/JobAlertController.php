<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobAlertRequest;
use App\Models\JobAlert;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class JobAlertController extends Controller implements HasMiddleware
{
    /**
     * Every action checks the policy before anything else runs, including
     * validation, so a stranger's request never gets past this point.
     */
    public static function middleware(): array
    {
        return [
            new Middleware('can:create,'.JobAlert::class, only: ['create', 'store']),
            new Middleware('can:update,alert', only: ['edit', 'update']),
            new Middleware('can:delete,alert', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        return view('alerts.index', [
            'alerts' => $request->user()->jobAlerts()->orderBy('id')->get(),
            'canCreate' => $request->user()->can('create', JobAlert::class),
        ]);
    }

    /**
     * The form can be prefilled from the query string, which is how the job
     * list's "save this search" link works. Nothing is stored until the form
     * is submitted and validated.
     */
    public function create(Request $request): View
    {
        $prefill = array_filter($request->only(JobAlert::FILTERS), is_string(...));

        return view('alerts.create', ['alert' => new JobAlert($prefill)]);
    }

    public function store(JobAlertRequest $request): RedirectResponse
    {
        $request->user()->jobAlerts()->create($request->validated());

        return to_route('alerts.index')->with('status', 'Alert disimpan.');
    }

    public function edit(JobAlert $alert): View
    {
        return view('alerts.edit', ['alert' => $alert]);
    }

    public function update(JobAlertRequest $request, JobAlert $alert): RedirectResponse
    {
        $alert->update($request->validated());

        return to_route('alerts.index')->with('status', 'Alert diperbarui.');
    }

    public function destroy(JobAlert $alert): RedirectResponse
    {
        $alert->delete();

        return to_route('alerts.index')->with('status', 'Alert dihapus.');
    }
}
