<?php

use App\Http\Controllers\Admin\ManualListingController;
use App\Http\Controllers\JobAlertController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\JobListingController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\StatusController;
use Illuminate\Support\Facades\Route;

// At most 18 digits: a longer number does not fit a PostgreSQL bigint, and
// looking it up would be a database error instead of a 404.
Route::patterns(array_fill_keys(['job', 'alert', 'application', 'listing'], '[0-9]{1,18}'));

Route::get('/', [JobListingController::class, 'index'])->name('jobs.index');
Route::get('/jobs/{job}', [JobListingController::class, 'show'])->name('jobs.show');
Route::get('/stats', StatsController::class)->name('stats');
Route::get('/status', StatusController::class)->name('status');

Route::middleware('auth')->group(function () {
    Route::get('/jobs/{job}/track', [JobListingController::class, 'track'])->name('jobs.track');

    Route::resource('alerts', JobAlertController::class)
        ->except('show');

    Route::resource('applications', JobApplicationController::class)
        ->only(['index', 'store', 'update', 'destroy']);

    Route::resource('admin/listings', ManualListingController::class)
        ->names('admin.listings')
        ->except('show');
});

// Without this an unknown address never reaches the web middleware, so the 404
// page would have no session and show "Masuk" to someone who is logged in.
// Any method, not Route::fallback(): that one is GET only and would turn a
// DELETE to an unknown address into a 405.
Route::any('{address}', fn () => abort(404))->where('address', '.*')->fallback();
