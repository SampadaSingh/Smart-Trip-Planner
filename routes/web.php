<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Traveler\DashboardController as TravelerDashboardController;
use App\Http\Controllers\Traveler\ItineraryController;
use App\Http\Controllers\Traveler\ProfileController as TravelerProfileController;
use App\Http\Controllers\Traveler\TripController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'pages.landing')->name('landing');
Route::view('/privacy', 'pages.privacy')->name('privacy');

Route::get('/dashboard', function (Request $request) {
    return redirect()->route($request->user()->hasRole('admin') ? 'admin.dashboard' : 'traveler.dashboard');
})->middleware(['auth', 'auth.session', 'role:traveler,admin'])->name('dashboard');

Route::middleware(['auth', 'auth.session', 'role:traveler'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'auth.session', 'role:traveler,admin'])->group(function () {
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [PasswordController::class, 'accountUpdate'])
        ->middleware('throttle:6,1')->name('account.password.update');
});

Route::middleware(['auth', 'auth.session', 'role:traveler'])
    ->prefix('app')
    ->name('traveler.')
    ->group(function () {
        Route::post('/trips/{trip}/itinerary-runs', [ItineraryController::class, 'store'])
            ->middleware('throttle:12,1')->name('itineraries.store');
        Route::get('/trips/{trip}/itinerary-runs/{run}', [ItineraryController::class, 'run'])
            ->whereNumber('run')->withTrashed()->name('itineraries.run');
        Route::get('/trips/{trip}/itineraries/{version}', [ItineraryController::class, 'show'])
            ->whereNumber('version')->withTrashed()->name('itineraries.show');
        Route::post('/trips/{trip}/itineraries/{version}/activate', [ItineraryController::class, 'activate'])
            ->whereNumber('version')->name('itineraries.activate');
        Route::post('/trips/{trip}/itineraries/{version}/edit', [ItineraryController::class, 'edit'])
            ->whereNumber('version')->middleware('throttle:12,1')->name('itineraries.edit');
        Route::post('/trips/{trip}/itineraries/{version}/add', [ItineraryController::class, 'add'])
            ->whereNumber('version')->middleware('throttle:12,1')->name('itineraries.add');
        Route::put('/trips/{trip}/stops', [TripController::class, 'stops'])->name('trips.stops');
        Route::post('/trips/{trip}/restore', [TripController::class, 'restore'])->withTrashed()->name('trips.restore');
        Route::resource('trips', TripController::class)->withTrashed(['show']);
        Route::get('/dashboard', TravelerDashboardController::class)->name('dashboard');
        Route::get('/profile', [TravelerProfileController::class, 'edit'])->name('profile');
        Route::put('/profile', [TravelerProfileController::class, 'update'])
            ->middleware('throttle:10,1')->name('profile.update');
    });

Route::middleware(['auth', 'auth.session', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');
    });

require __DIR__.'/auth.php';
require __DIR__.'/geographic.php';
