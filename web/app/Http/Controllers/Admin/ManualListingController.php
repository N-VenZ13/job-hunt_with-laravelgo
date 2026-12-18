<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ManualListingRequest;
use App\Models\ManualListing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class ManualListingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.ManualListing::class, only: ['index']),
            new Middleware('can:create,'.ManualListing::class, only: ['create', 'store']),
            new Middleware('can:update,listing', only: ['edit', 'update']),
            new Middleware('can:delete,listing', only: ['destroy']),
        ];
    }

    public function index(): View
    {
        return view('admin.listings.index', [
            'listings' => ManualListing::query()->orderByDesc('id')->paginate(20),
        ]);
    }

    public function create(): View
    {
        $lastDay = now(config('app.display_timezone'))->addDays(ManualListing::DEFAULT_DAYS);

        return view('admin.listings.create', [
            'listing' => new ManualListing(['expires_at' => ManualListing::expiryAfter($lastDay->toDateString())]),
        ]);
    }

    public function store(ManualListingRequest $request): RedirectResponse
    {
        ManualListing::create($request->listingAttributes());

        return to_route('admin.listings.index')->with('status', 'Lowongan disimpan.');
    }

    public function edit(ManualListing $listing): View
    {
        return view('admin.listings.edit', ['listing' => $listing]);
    }

    public function update(ManualListingRequest $request, ManualListing $listing): RedirectResponse
    {
        $listing->update($request->listingAttributes());

        return to_route('admin.listings.index')->with('status', 'Lowongan diperbarui.');
    }

    /**
     * Only this row goes. The fetcher closes the published listing, so it
     * stays in the tracker of anyone who applied.
     */
    public function destroy(ManualListing $listing): RedirectResponse
    {
        $listing->delete();

        return to_route('admin.listings.index')->with('status', 'Lowongan dihapus.');
    }
}
