<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Traveler\DashboardController as TravelerDashboardController;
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
