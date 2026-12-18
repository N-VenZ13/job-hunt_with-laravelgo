<?php

use App\Http\Controllers\Admin\ManualListingController;
use App\Http\Controllers\JobAlertController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\JobListingController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\StatusController;
use Illuminate\Support\Facades\Route;

Route::get('/', [JobListingController::class, 'index'])->name('jobs.index');
Route::get('/jobs/{job}', [JobListingController::class, 'show'])->whereNumber('job')->name('jobs.show');
Route::get('/stats', StatsController::class)->name('stats');
Route::get('/status', StatusController::class)->name('status');

Route::middleware('auth')->group(function () {
    Route::get('/jobs/{job}/track', [JobListingController::class, 'track'])->whereNumber('job')->name('jobs.track');

    Route::resource('alerts', JobAlertController::class)
        ->except('show')
        ->where(['alert' => '[0-9]+']);

    Route::resource('applications', JobApplicationController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->where(['application' => '[0-9]+']);

    Route::resource('admin/listings', ManualListingController::class)
        ->names('admin.listings')
        ->except('show')
        ->where(['listing' => '[0-9]+']);
});
