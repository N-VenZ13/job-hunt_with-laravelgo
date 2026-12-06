<?php

use App\Http\Controllers\JobAlertController;
use App\Http\Controllers\JobListingController;
use Illuminate\Support\Facades\Route;

Route::get('/', [JobListingController::class, 'index'])->name('jobs.index');
Route::get('/jobs/{job}', [JobListingController::class, 'show'])->whereNumber('job')->name('jobs.show');

Route::middleware('auth')->group(function () {
    Route::resource('alerts', JobAlertController::class)
        ->except('show')
        ->where(['alert' => '[0-9]+']);
});
